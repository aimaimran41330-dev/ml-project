<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Application;
use App\AuthService;
use App\Database;
use App\Http\Cors;
use App\Http\Request;
use App\HttpMlClient;
use App\OrderCatalog;
use App\PredictionRepository;

$database = new Database(getenv('DB_PATH') ?: __DIR__ . '/../var/app.sqlite');
$application = new Application(
    new AuthService($database->pdo()),
    OrderCatalog::fromDirectory(getenv('DATASET_DIR') ?: __DIR__ . '/../../dataset'),
    new PredictionRepository($database->pdo()),
    new HttpMlClient(getenv('ML_SERVICE_URL') ?: 'http://localhost:5000'),
    Cors::fromEnv(getenv('CORS_ORIGINS') ?: 'http://localhost:4200,http://localhost:8080'),
);
$application->handle(Request::fromGlobals())->send();
