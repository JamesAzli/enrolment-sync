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
use App\Import\ImportApplyService;

function sendJson(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// GET /api/imports/{id}/preview
if (
    $method === 'GET'
    && preg_match('#^/api/imports/([0-9]+)/preview$#', $path, $matches)
) {
    $batchId = (int) $matches[1];

    $afterId = filter_var(
        $_GET['after_id'] ?? 0,
        FILTER_VALIDATE_INT
    );

    $limit = filter_var(
        $_GET['limit'] ?? 50,
        FILTER_VALIDATE_INT
    );

    if ($batchId < 1 || $afterId === false || $afterId < 0) {
        sendJson(['error' => 'Invalid batch ID or after_id.'], 400);
    }

    if ($limit === false || $limit < 1 || $limit > 500) {
        sendJson([
            'error' => 'Limit must be between 1 and 500.',
        ], 400);
    }

    $action = $_GET['action'] ?? null;

    $allowedActions = [
        'create',
        'update',
        'unchanged',
        'skip',
        'conflict',
    ];

    if (
        $action !== null
        && !in_array($action, $allowedActions, true)
    ) {
        sendJson(['error' => 'Invalid action filter.'], 400);
    }

    try {
        $pdo = ConnectionFactory::createFromEnvironment();
        $repository = new ImportStagingRepository($pdo);

        $batch = $repository->findBatch($batchId);

        if ($batch === null) {
            sendJson(['error' => 'Import batch not found.'], 404);
        }

        if (!in_array($batch['status'], ['previewed', 'applied'], true)) {
            sendJson([
                'error' => 'Import preview is not available.',
                'status' => $batch['status'],
            ], 409);
        }

        // Fetch one extra row to determine whether another page exists.
        $results = $repository->fetchDiffResults(
            $batchId,
            $afterId,
            $limit + 1,
            $action
        );

        $hasMore = count($results) > $limit;

        if ($hasMore) {
            array_pop($results);
        }

        $rows = [];

        foreach ($results as $row) {
            $data = json_decode(
                $row['data'] ?? '{}',
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $rows[] = [
                'line' => (int) $row['line_number'] - 1,
                'email' => $data['email'] ?? '',
                'first_name' => $data['first_name'] ?? '',
                'last_name' => $data['last_name'] ?? '',
                'course_code' => $data['course_code'] ?? '',
                'role' => $data['role'] ?? '',
                'starts_at' => $data['starts_at'] ?? '',
                'ends_at' => $data['ends_at'] ?? '',
                'status' => $data['status'] ?? '',
                'source_updated_at' => $data['source_updated_at'] ?? '',
                'action' => $row['action'],
                'reason' => $row['reason'],
            ];
        }
        $nextAfterId = $results === []
            ? $afterId
            : (int) end($results)['id'];

        sendJson([
            'batch_id' => $batchId,
            'status' => $batch['status'],
            'after_id' => $afterId,
            'next_after_id' => $nextAfterId,
            'limit' => $limit,
            'has_more' => $hasMore,
            'rows' => $rows,
        ]);
    } catch (Throwable $exception) {
        error_log($exception->getMessage());

        sendJson([
            'error' => 'Unable to retrieve import preview.',
        ], 500);
    }
}

// GET /api/imports/{id}/rejects
if (
    $method === 'GET'
    && preg_match('#^/api/imports/([0-9]+)/rejects$#', $path, $matches)
) {
    $batchId = (int) $matches[1];

    if ($batchId < 1) {
        sendJson(['error' => 'Invalid batch ID.'], 400);
    }

    try {
        $pdo = ConnectionFactory::createFromEnvironment();
        $repository = new ImportStagingRepository($pdo);

        $batch = $repository->findBatch($batchId);

        if ($batch === null) {
            sendJson(['error' => 'Import batch not found.'], 404);
        }

        if (!in_array($batch['status'], ['previewed', 'applied'], true)) {
            sendJson([
                'error' => 'Rejected rows are not available.',
                'status' => $batch['status'],
            ], 409);
        }

        $rejectedRows = $repository->fetchRejectedRows($batchId);

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new RuntimeException('Unable to create CSV output.');
        }

        $headers = [
            'line',
            'email',
            'first_name',
            'last_name',
            'course_code',
            'role',
            'starts_at',
            'ends_at',
            'status',
            'source_updated_at',
            'action',
            'reason',
        ];

        fputcsv($stream, $headers, ',', '"', '');

        foreach ($rejectedRows as $row) {
            $data = json_decode(
                $row['data'] ?? '{}',
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            fputcsv($stream, [
                (int) $row['line_number'] - 1,
                $data['email'] ?? '',
                $data['first_name'] ?? '',
                $data['last_name'] ?? '',
                $data['course_code'] ?? '',
                $data['role'] ?? '',
                $data['starts_at'] ?? '',
                $data['ends_at'] ?? '',
                $data['status'] ?? '',
                $data['source_updated_at'] ?? '',
                $row['action'],
                $row['reason'],
            ], ',', '"', '');
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        header('Content-Type: text/csv; charset=utf-8');
        header(
            'Content-Disposition: attachment; filename="rejects.csv"'
        );

        echo $csv;
        exit;
    } catch (Throwable $exception) {
        error_log($exception->getMessage());

        sendJson([
            'error' => 'Unable to generate rejects CSV.',
        ], 500);
    }
}

// POST /api/imports/{id}/apply
if (
    $method === 'POST'
    && preg_match('#^/api/imports/([0-9]+)/apply$#', $path, $matches)
) {
    $batchId = (int) $matches[1];

    if ($batchId < 1) {
        sendJson(['error' => 'Invalid batch ID.'], 400);
    }

    try {
        $pdo = ConnectionFactory::createFromEnvironment();
        $repository = new ImportStagingRepository($pdo);

        $batch = $repository->findBatch($batchId);

        if ($batch === null) {
            sendJson(['error' => 'Import batch not found.'], 404);
        }

        if ($batch['status'] !== 'previewed') {
            sendJson([
                'error' => 'Only previewed import batches can be applied.',
                'status' => $batch['status'],
            ], 409);
        }

        $applyService = new ImportApplyService($repository);
        $applyService->apply($batchId);

        sendJson([
            'message' => 'Import applied successfully.',
            'batch_id' => $batchId,
            'status' => 'applied',
        ]);
    } catch (Throwable $exception) {
        error_log($exception->getMessage());

        sendJson([
            'error' => 'Unable to apply import.',
        ], 500);
    }
}

// POST /api/imports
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

$tempDirectory = null;
$filePath = null;
$response = null;
$responseStatus = 201;

try {
    $tempDirectory = sys_get_temp_dir()
        . '/enrolment-sync-'
        . bin2hex(random_bytes(8));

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

    $response = [
        'message' => 'Import preview generated successfully.',
        'batch_id' => $batchId,
        'filename' => $filename,
        'status' => 'previewed',
    ];
} catch (Throwable $exception) {
    error_log($exception->getMessage());

    $response = [
        'error' => 'Unable to process the uploaded CSV.',
    ];

    $responseStatus = 500;
} finally {
    if ($filePath !== null && is_file($filePath)) {
        unlink($filePath);
    }

    if ($tempDirectory !== null && is_dir($tempDirectory)) {
        rmdir($tempDirectory);
    }
}

sendJson($response, $responseStatus);
