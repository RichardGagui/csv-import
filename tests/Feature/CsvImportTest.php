<?php

namespace Tests\Feature;

use App\Jobs\ProcessCsvImport;
use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CsvImportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 정상 업로드 → 202 반환 + queued 상태 + job 디스패치 확인
     */
    public function test_valid_csv_upload_is_accepted_and_queued(): void
    {
        Queue::fake();
        Storage::fake('local');

        $csv = $this->makeCsv([
            ['patient_id', 'full_name', 'email', 'appointment_date', 'visit_type'],
            ['PAT001', 'Alice Smith', 'alice@example.com', now()->addDays(10)->toIso8601String(), 'new_patient'],
            ['PAT002', 'Bob Jones',   'bob@example.com',   now()->addDays(20)->toIso8601String(), 'follow_up'],
        ]);

        $response = $this->postJson('/api/import', ['file' => $csv]);

        $response->assertStatus(202)
                 ->assertJsonStructure(['import_id']);

        $importId = $response->json('import_id');

        $this->assertDatabaseHas('imports', [
            'id'     => $importId,
            'status' => 'queued',
        ]);

        Queue::assertPushed(ProcessCsvImport::class);
    }

    /**
     * 잘못된 행 → job 실행 후 에러 기록 확인
     */
    public function test_csv_with_invalid_rows_records_errors_after_processing(): void
    {
        Storage::fake('local');

        $csv = $this->makeCsv([
            ['patient_id', 'full_name', 'email', 'appointment_date', 'visit_type'],
            ['XY', 'Alice', 'not-an-email', now()->subDay()->toIso8601String(), 'invalid_type'],
        ]);

        $response = $this->postJson('/api/import', ['file' => $csv]);
        $response->assertStatus(202);

        $importId = $response->json('import_id');
        $import   = Import::find($importId);

        // job을 테스트에서 동기로 실행
        (new ProcessCsvImport($import))->handle();

        $statusResponse = $this->getJson("/api/import/{$importId}");

        $statusResponse->assertStatus(200)
                       ->assertJsonPath('status', 'completed');

        $this->assertGreaterThanOrEqual(3, $statusResponse->json('error_count'));

        $columns = array_column($statusResponse->json('errors'), 'column');
        $this->assertContains('patient_id', $columns);
        $this->assertContains('email', $columns);
        $this->assertContains('visit_type', $columns);
    }

    /**
     * 파일 없이 업로드 → 422
     */
    public function test_upload_without_file_returns_422(): void
    {
        $response = $this->postJson('/api/import', []);
        $response->assertStatus(422)
                 ->assertJsonStructure(['errors' => ['file']]);
    }

    /**
     * 존재하지 않는 import ID → 404
     */
    public function test_status_of_unknown_import_returns_404(): void
    {
        $this->getJson('/api/import/99999')->assertStatus(404);
    }

    // -------------------------------------------------------------------------
    // Helper
    // -------------------------------------------------------------------------

    private function makeCsv(array $rows): UploadedFile
    {
        $content = implode("\n", array_map(fn($row) => implode(',', $row), $rows));
        $tmpPath = tempnam(sys_get_temp_dir(), 'csv_test_') . '.csv';
        file_put_contents($tmpPath, $content);

        return new UploadedFile($tmpPath, 'appointments.csv', 'text/csv', null, true);
    }
}