<?php

declare(strict_types=1);

namespace App;

use App\Http\Cors;
use App\Http\Request;
use App\Http\Response;

/** Front controller logic: routing, authentication, validation and orchestration of the ML service. */
final class Application
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly OrderCatalog $orders,
        private readonly PredictionRepository $predictions,
        private readonly MlClient $ml,
        private readonly Cors $cors,
    ) {
    }

    public function handle(Request $request): Response
    {
        if ($request->method === 'OPTIONS') {
            return $this->cors->apply($request, new Response(204));
        }
        try {
            $response = $this->route($request);
        } catch (\Throwable $e) {
            error_log('Unhandled error: ' . $e->getMessage());
            $response = new Response(500, ['error' => 'Internal server error']);
        }

        return $this->cors->apply($request, $response);
    }

    private function route(Request $request): Response
    {
        $method = $request->method;
        $path = $request->path;

        if ($method === 'GET' && $path === '/health') {
            return $this->health();
        }
        if ($method === 'POST' && $path === '/auth/register') {
            return $this->register($request);
        }
        if ($method === 'POST' && $path === '/auth/login') {
            return $this->login($request);
        }

        $user = $this->auth->authenticate($request->bearerToken());
        $isProtected = $path === '/auth/me' || $path === '/auth/logout' || $path === '/predict'
            || $path === '/orders' || $path === '/predictions'
            || preg_match('#^/(orders|predictions)/[^/]+$#', $path) === 1;
        if ($isProtected && $user === null) {
            return new Response(401, ['error' => 'Authentication required'], ['WWW-Authenticate' => 'Bearer']);
        }
        if ($user === null) {
            return new Response(404, ['error' => 'Not found']);
        }

        if ($method === 'GET' && $path === '/auth/me') {
            return new Response(200, $user);
        }
        if ($method === 'POST' && $path === '/auth/logout') {
            $token = $request->bearerToken();
            if ($token !== null) {
                $this->auth->logout($token);
            }

            return new Response(204);
        }
        if ($method === 'GET' && $path === '/orders') {
            return $this->listOrders($request);
        }
        if ($method === 'GET' && preg_match('#^/orders/([A-Za-z0-9_-]{1,64})$#', $path, $m) === 1) {
            $order = $this->orders->find($m[1]);

            return $order === null
                ? new Response(404, ['error' => 'Order not found'])
                : new Response(200, $order);
        }
        if ($method === 'POST' && $path === '/predict') {
            return $this->predict($request, $user['id']);
        }
        if ($method === 'GET' && $path === '/predictions') {
            return new Response(200, ['items' => $this->predictions->listForUser($user['id'])]);
        }
        if ($method === 'GET' && preg_match('#^/predictions/(\d+)$#', $path, $m) === 1) {
            $item = $this->predictions->findForUser($user['id'], (int) $m[1]);

            return $item === null
                ? new Response(404, ['error' => 'Prediction not found'])
                : new Response(200, $item);
        }

        return new Response(404, ['error' => 'Not found']);
    }

    private function health(): Response
    {
        $ml = $this->ml->health();
        $reachable = $ml['status'] === 200;

        return new Response(200, [
            'status' => $reachable ? 'ok' : 'degraded',
            'service' => 'php-api',
            'ml_service' => $reachable ? $ml['body'] : ['status' => 'unreachable'],
            'dataset' => $this->orders->source(),
        ]);
    }

    private function register(Request $request): Response
    {
        $data = $request->json();
        if ($data === null) {
            return new Response(400, ['error' => 'Expected a JSON object']);
        }
        $username = is_string($data['username'] ?? null) ? $data['username'] : '';
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        $errors = AuthService::validateCredentials($username, $password);
        if ($errors !== []) {
            return new Response(422, ['error' => 'Validation failed', 'fields' => $errors]);
        }
        $user = $this->auth->register($username, $password);
        if ($user === null) {
            return new Response(409, ['error' => 'Username already taken']);
        }

        return new Response(201, $user);
    }

    private function login(Request $request): Response
    {
        $data = $request->json();
        if ($data === null) {
            return new Response(400, ['error' => 'Expected a JSON object']);
        }
        $username = is_string($data['username'] ?? null) ? $data['username'] : '';
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        $session = $this->auth->login($username, $password);
        if ($session === null) {
            return new Response(401, ['error' => 'Invalid username or password']);
        }

        return new Response(200, $session + ['token_type' => 'Bearer']);
    }

    private function listOrders(Request $request): Response
    {
        $page = (int) ($request->query['page'] ?? 1);
        $perPage = (int) ($request->query['per_page'] ?? 10);
        $state = $request->query['state'] ?? null;
        $status = $request->query['status'] ?? null;

        return new Response(200, $this->orders->page($page, $perPage, $state, $status));
    }

    private function predict(Request $request, int $userId): Response
    {
        $data = $request->json();
        if ($data === null) {
            return new Response(400, ['error' => 'Expected a JSON object']);
        }
        $orderId = null;
        $errors = [];
        if (array_key_exists('order_id', $data)) {
            $candidate = $data['order_id'];
            unset($data['order_id']);
            if (is_string($candidate) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $candidate) === 1) {
                $orderId = $candidate;
            } else {
                $errors['order_id'] = 'must be 1-64 letters, digits, dash or underscore';
            }
        }
        $errors += FeatureValidator::validate($data);
        if ($errors !== []) {
            return new Response(422, ['error' => 'Validation failed', 'fields' => $errors]);
        }

        $features = FeatureValidator::normalize($data);
        $ml = $this->ml->predict($features);
        if ($ml['status'] === 400) {
            return new Response(422, ['error' => 'Model rejected the input', 'detail' => $ml['body']]);
        }
        if ($ml['status'] !== 200) {
            return new Response(502, ['error' => 'Model service unavailable']);
        }

        $body = $ml['body'];
        $prediction = $body['prediction'] ?? null;
        $happy = (is_numeric($prediction) && (int) $prediction === 1) || $prediction === 'happy';
        $probabilities = $body['probabilities'] ?? null;
        $happyProbability = is_array($probabilities) && isset($probabilities[1]) && is_numeric($probabilities[1])
            ? (float) $probabilities[1]
            : null;

        $saved = $this->predictions->save($userId, $orderId, $features, $body, $happy, $happyProbability);

        return new Response(200, $saved + [
            'prediction' => $prediction,
            'probabilities' => $probabilities,
            'explanations' => $body['explanations'] ?? [],
            'disclaimer' => 'Research/teaching prototype only.',
            'served_by' => 'php-api',
        ]);
    }
}
