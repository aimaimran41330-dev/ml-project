<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\AuthService;
use App\Database;
use App\Http\Cors;
use App\Http\Request;
use App\Http\Response;
use App\OrderCatalog;
use App\PredictionRepository;
use PHPUnit\Framework\TestCase;

/** Exercises the whole API (routing, auth, validation, ML orchestration) without a web server. */
final class ApplicationTest extends TestCase
{
    private Application $app;
    private FakeMlClient $ml;
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/app_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir . '/demo_orders.csv', "order_id,price,customer_state\nDEMO-001,10,SP\nDEMO-002,20,RJ\n");
        $db = new Database(':memory:');
        $this->ml = new FakeMlClient();
        $this->app = new Application(
            new AuthService($db->pdo()),
            OrderCatalog::fromDirectory($this->dir),
            new PredictionRepository($db->pdo()),
            $this->ml,
            new Cors(['http://localhost:8080']),
        );
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    /**
     * @param array<string,mixed>|null $json
     * @param array<string,string> $headers
     * @param array<string,string> $query
     */
    private function call(string $method, string $path, ?array $json = null, array $headers = [], array $query = []): Response
    {
        return $this->app->handle(new Request(
            $method,
            $path,
            $headers,
            $json === null ? '' : (string) json_encode($json),
            $query,
        ));
    }

    /** @return array<string,string> */
    private function login(): array
    {
        $this->call('POST', '/auth/register', ['username' => 'aima_01', 'password' => 'secret-pass']);
        $response = $this->call('POST', '/auth/login', ['username' => 'aima_01', 'password' => 'secret-pass']);
        $token = $response->body['token'] ?? '';

        return ['authorization' => 'Bearer ' . (is_string($token) ? $token : '')];
    }

    public function testHealthReportsMlService(): void
    {
        $response = $this->call('GET', '/health');
        $this->assertSame(200, $response->status);
        $this->assertSame('ok', $response->body['status'] ?? null);
        $this->ml->status = 502;
        $this->assertSame('degraded', $this->call('GET', '/health')->body['status'] ?? null);
    }

    public function testRegisterLoginAndMe(): void
    {
        $this->assertSame(201, $this->call('POST', '/auth/register', ['username' => 'aima_01', 'password' => 'secret-pass'])->status);
        $this->assertSame(409, $this->call('POST', '/auth/register', ['username' => 'aima_01', 'password' => 'secret-pass'])->status);
        $this->assertSame(422, $this->call('POST', '/auth/register', ['username' => 'x', 'password' => '1'])->status);
        $this->assertSame(401, $this->call('POST', '/auth/login', ['username' => 'aima_01', 'password' => 'wrong'])->status);
        $headers = $this->login();
        $me = $this->call('GET', '/auth/me', null, $headers);
        $this->assertSame(200, $me->status);
        $this->assertSame('aima_01', $me->body['username'] ?? null);
    }

    public function testProtectedRoutesNeedToken(): void
    {
        foreach (['/auth/me', '/orders', '/orders/DEMO-001', '/predictions'] as $path) {
            $this->assertSame(401, $this->call('GET', $path)->status, $path);
        }
        $this->assertSame(401, $this->call('POST', '/predict', FeatureValidatorTest::validInput())->status);
        $this->assertSame(404, $this->call('GET', '/does-not-exist', null, $this->login())->status);
    }

    public function testCatalogListingAndDetails(): void
    {
        $headers = $this->login();
        $list = $this->call('GET', '/orders', null, $headers, ['per_page' => '1']);
        $this->assertSame(200, $list->status);
        $this->assertSame(2, $list->body['total'] ?? null);
        $this->assertSame(200, $this->call('GET', '/orders/DEMO-001', null, $headers)->status);
        $this->assertSame(404, $this->call('GET', '/orders/NOPE', null, $headers)->status);
    }

    public function testPredictionFlowSavesResult(): void
    {
        $headers = $this->login();
        $payload = FeatureValidatorTest::validInput() + ['order_id' => 'DEMO-001'];
        $response = $this->call('POST', '/predict', $payload, $headers);
        $this->assertSame(200, $response->status);
        $this->assertSame('happy', $response->body['label'] ?? null);
        $this->assertSame('php-api', $response->body['served_by'] ?? null);
        $this->assertCount(1, $this->ml->received);
        $this->assertArrayNotHasKey('order_id', $this->ml->received[0]);

        $history = $this->call('GET', '/predictions', null, $headers);
        $items = $history->body['items'] ?? [];
        $this->assertIsArray($items);
        $this->assertCount(1, $items);
        $id = $response->body['id'] ?? 0;
        $detail = $this->call('GET', '/predictions/' . (is_int($id) ? $id : 0), null, $headers);
        $this->assertSame(200, $detail->status);
        $this->assertSame('DEMO-001', $detail->body['order_id'] ?? null);
    }

    public function testPredictionIsPrivateToItsUser(): void
    {
        $first = $this->login();
        $id = $this->call('POST', '/predict', FeatureValidatorTest::validInput(), $first)->body['id'] ?? 0;
        $this->call('POST', '/auth/register', ['username' => 'second_user', 'password' => 'another-pass']);
        $login = $this->call('POST', '/auth/login', ['username' => 'second_user', 'password' => 'another-pass']);
        $token = $login->body['token'] ?? '';
        $other = ['authorization' => 'Bearer ' . (is_string($token) ? $token : '')];
        $this->assertSame(404, $this->call('GET', '/predictions/' . (is_int($id) ? $id : 0), null, $other)->status);
    }

    public function testInvalidPredictionInputIsRejectedBeforeMl(): void
    {
        $headers = $this->login();
        $bad = FeatureValidatorTest::validInput();
        $bad['purchase_month'] = 99;
        $response = $this->call('POST', '/predict', $bad, $headers);
        $this->assertSame(422, $response->status);
        $this->assertCount(0, $this->ml->received);
    }

    public function testMlOutageReturnsBadGateway(): void
    {
        $headers = $this->login();
        $this->ml->status = 502;
        $this->assertSame(502, $this->call('POST', '/predict', FeatureValidatorTest::validInput(), $headers)->status);
    }

    public function testCorsPreflightAndHeaders(): void
    {
        $preflight = $this->call('OPTIONS', '/predict', null, ['origin' => 'http://localhost:8080']);
        $this->assertSame(204, $preflight->status);
        $this->assertSame('http://localhost:8080', $preflight->headers['Access-Control-Allow-Origin'] ?? null);

        $allowed = $this->call('GET', '/health', null, ['origin' => 'http://localhost:8080']);
        $this->assertSame('http://localhost:8080', $allowed->headers['Access-Control-Allow-Origin'] ?? null);

        $blocked = $this->call('GET', '/health', null, ['origin' => 'http://evil.example']);
        $this->assertArrayNotHasKey('Access-Control-Allow-Origin', $blocked->headers);
    }
}
