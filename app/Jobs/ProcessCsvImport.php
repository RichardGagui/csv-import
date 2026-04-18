<?php

namespace App\Jobs;

use App\Models\Appointment;
use App\Models\Import;
use App\Models\ImportError;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProcessCsvImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 1800;

    private const CHUNK_SIZE = 500;
    private const VALID_VISIT_TYPES = ['new_patient', 'follow_up', 'urgent', 'telehealth'];

    public function __construct(private readonly Import $import) {}

    public function handle(): void
    {
        $this->import->markProcessing();

        try {
            $filePath = Storage::path($this->import->file_path);
            $handle   = fopen($filePath, 'r');

            if ($handle === false) {
                throw new \RuntimeException("Cannot open file: {$filePath}");
            }

            $headers = fgetcsv($handle);
            if ($headers === false) {
                throw new \RuntimeException('CSV file is empty or unreadable.');
            }

            $totalRows = $this->countRows($filePath);
            $this->import->update(['total_rows' => $totalRows]);

            $seenPatientIds = [];
            $seenEmails     = [];
            $rowNumber      = 1;
            $chunk          = [];
            $errorBuffer    = [];

            while (($row = fgetcsv($handle)) !== false) {
                $rowNumber++;

                if (empty(array_filter($row))) continue;

                $errors = $this->validateRow($row, $rowNumber, $seenPatientIds, $seenEmails);

                if (empty($errors)) {
                    $chunk[] = [
                        'import_id'        => $this->import->id,
                        'patient_id'       => trim($row[0]),
                        'full_name'        => trim($row[1]),
                        'email'            => strtolower(trim($row[2])),
                        'appointment_date' => Carbon::parse(trim($row[3]))->format('Y-m-d H:i:s'),
                        'visit_type'       => trim($row[4]),
                        'created_at'       => now(),
                        'updated_at'       => now(),
                    ];
                    $seenPatientIds[trim($row[0])]             = true;
                    $seenEmails[strtolower(trim($row[2]))]     = true;
                } else {
                    $errorBuffer = array_merge($errorBuffer, $errors);
                }

                if (count($chunk) >= self::CHUNK_SIZE) {
                    $this->flushChunk($chunk, $errorBuffer);
                    $this->import->incrementProcessed(count($chunk));
                    $chunk       = [];
                    $errorBuffer = [];
                }
            }

            fclose($handle);

            if (!empty($chunk) || !empty($errorBuffer)) {
                $this->flushChunk($chunk, $errorBuffer);
                $this->import->incrementProcessed(count($chunk));
            }

            $this->import->markCompleted();

        } catch (\Throwable $e) {
            Log::error('CSV import failed', ['import_id' => $this->import->id, 'error' => $e->getMessage()]);
            $this->import->markFailed();
            throw $e;
        }
    }

    private function flushChunk(array $validRows, array $errors): void
    {
        DB::transaction(function () use ($validRows, $errors) {
            if (!empty($validRows)) {
                DB::table('appointments')->insert($validRows);
            }
            if (!empty($errors)) {
                DB::table('import_errors')->insert($errors);
                $this->import->increment('error_count', count($errors));
            }
        });
    }

    private function validateRow(array $row, int $rowNumber, array &$seenPatientIds, array &$seenEmails): array
    {
        if (count($row) < 5) {
            return [['import_id' => $this->import->id, 'row' => $rowNumber, 'column' => 'row',
                     'message' => 'Row has fewer than 5 columns.', 'created_at' => now(), 'updated_at' => now()]];
        }

        [$patientId, $fullName, $email, $appointmentDate, $visitType] = array_map('trim', $row);
        $errors = [];

        if (empty($patientId)) {
            $errors[] = $this->error($rowNumber, 'patient_id', 'patient_id is required.');
        } elseif (!preg_match('/^[a-zA-Z0-9]{6,20}$/', $patientId)) {
            $errors[] = $this->error($rowNumber, 'patient_id', 'patient_id must be alphanumeric, 6-20 characters.');
        } elseif (isset($seenPatientIds[$patientId])) {
            $errors[] = $this->error($rowNumber, 'patient_id', "patient_id '{$patientId}' is duplicated within the file.");
        }

        if (empty($fullName)) {
            $errors[] = $this->error($rowNumber, 'full_name', 'full_name is required.');
        } elseif (strlen($fullName) > 200) {
            $errors[] = $this->error($rowNumber, 'full_name', 'full_name must not exceed 200 characters.');
        }

        if (empty($email)) {
            $errors[] = $this->error($rowNumber, 'email', 'email is required.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = $this->error($rowNumber, 'email', "'{$email}' is not a valid email address.");
        } elseif (isset($seenEmails[strtolower($email)])) {
            $errors[] = $this->error($rowNumber, 'email', "email '{$email}' is duplicated within the file.");
        }

        if (empty($appointmentDate)) {
            $errors[] = $this->error($rowNumber, 'appointment_date', 'appointment_date is required.');
        } else {
            try {
                $date = Carbon::parse($appointmentDate);
                if ($date->isPast()) {
                    $errors[] = $this->error($rowNumber, 'appointment_date', 'appointment_date must be a future date.');
                }
            } catch (\Exception) {
                $errors[] = $this->error($rowNumber, 'appointment_date', 'appointment_date must be a valid ISO 8601 date.');
            }
        }

        if (empty($visitType)) {
            $errors[] = $this->error($rowNumber, 'visit_type', 'visit_type is required.');
        } elseif (!in_array($visitType, self::VALID_VISIT_TYPES, true)) {
            $errors[] = $this->error($rowNumber, 'visit_type', 'visit_type must be one of: ' . implode(', ', self::VALID_VISIT_TYPES));
        }

        return $errors;
    }

    private function error(int $row, string $column, string $message): array
    {
        return ['import_id' => $this->import->id, 'row' => $row, 'column' => $column,
                'message' => $message, 'created_at' => now(), 'updated_at' => now()];
    }

    private function countRows(string $filePath): int
    {
        $handle = fopen($filePath, 'r');
        $count  = 0;
        while (fgets($handle) !== false) { $count++; }
        fclose($handle);
        return max(0, $count - 1);
    }

    public function failed(\Throwable $exception): void
    {
        $this->import->markFailed();
    }
}