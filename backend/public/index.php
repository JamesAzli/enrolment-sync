<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\Csv\CsvParser;
use App\Database\ConnectionFactory;
use App\Import\CsvImportStager;
use App\Import\ImportDiffService;
use App\Import\ImportPreviewService;
use App\Import\ImportStagingRepository;
use App\Import\StagedEnrolmentValidator;
use App\Validation\EnrolmentValidator;

function sendJson(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($method !== 'POST' || $path !== '/api/imports') {
    sendJson(['error' => 'Endpoint not found.'], 404);
}

if (!isset($_FILES['file'])) {
    sendJson(['error' => 'A CSV file is required.'], 400);
}

$upload = $_FILES['file'];

if ($upload['error'] !== UPLOAD_ERR_OK) {
    sendJson([
        'error' => 'File upload failed.',
        'upload_error' => $upload['error'],
    ], 400);
}

$filename = basename($upload['name']);

if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'csv') {
    sendJson(['error' => 'Only CSV files are accepted.'], 400);
}

if (!is_uploaded_file($upload['tmp_name'])) {
    sendJson(['error' => 'Invalid file upload.'], 400);
}

$tempDirectory = sys_get_temp_dir()
    . '/enrolment-sync-'
    . bin2hex(random_bytes(8));

try {
    if (!mkdir($tempDirectory, 0700)) {
        throw new RuntimeException('Unable to create temporary directory.');
    }

    $filePath = $tempDirectory . '/' . $filename;

    if (!move_uploaded_file($upload['tmp_name'], $filePath)) {
        throw new RuntimeException('Unable to store uploaded file.');
    }

    $pdo = ConnectionFactory::createFromEnvironment();
    $repository = new ImportStagingRepository($pdo);

    $stager = new CsvImportStager(
        new CsvParser(),
        $repository
    );

    $validator = new StagedEnrolmentValidator(
        $repository,
        new EnrolmentValidator()
    );

    $previewService = new ImportPreviewService(
        $stager,
        $validator,
        new ImportDiffService($repository),
        $repository
    );

    $batchId = $previewService->preview($filePath);

    sendJson([
        'message' => 'Import preview generated successfully.',
        'batch_id' => $batchId,
        'filename' => $filename,
        'status' => 'previewed',
    ], 201);
} catch (Throwable $exception) {
    error_log($exception->getMessage());

    sendJson([
        'error' => 'Unable to process the uploaded CSV.',
    ], 500);
} finally {
    if (isset($filePath) && is_file($filePath)) {
        unlink($filePath);
    }

    if (is_dir($tempDirectory)) {
        rmdir($tempDirectory);
    }
}
