<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessCsvImport;
use App\Models\Import;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ImportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:102400'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $path   = $request->file('file')->store('imports');
        $import = Import::create(['file_path' => $path, 'status' => 'queued']);

        ProcessCsvImport::dispatch($import);

        return response()->json(['import_id' => $import->id], 202);
    }

    public function show(int $id): JsonResponse
    {
        $import = Import::find($id);
        if (!$import) {
            return response()->json(['message' => 'Import not found.'], 404);
        }

        $errors = $import->errors()
            ->select('row', 'column', 'message')
            ->orderBy('row')
            ->limit(100)
            ->get();

        return response()->json([
            'import_id'      => $import->id,
            'status'         => $import->status,
            'total_rows'     => $import->total_rows,
            'processed_rows' => $import->processed_rows,
            'error_count'    => $import->error_count,
            'errors'         => $errors,
        ]);
    }
}