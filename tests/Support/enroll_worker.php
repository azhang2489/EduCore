<?php

use App\Exceptions\EnrollmentException;
use App\Models\Student;
use App\Services\EnrollmentService;
use Illuminate\Contracts\Console\Kernel;

// Uso: php enroll_worker.php {studentId} {sectionId}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Seguro: nunca operar contra la base real.
if (config('database.connections.mysql.database') !== 'educore_test') {
    echo 'WRONG_DB';
    exit(1);
}

try {
    app(EnrollmentService::class)->enroll(Student::findOrFail((int) $argv[1]), (int) $argv[2]);
    echo 'OK';
} catch (EnrollmentException $e) {
    echo 'REJECTED';
} catch (Throwable $e) {
    echo 'ERROR: '.$e->getMessage();
}
