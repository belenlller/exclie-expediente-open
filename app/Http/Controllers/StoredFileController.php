<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Services\DoctorResourceFileAccess;
use App\Models\StoredFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class StoredFileController extends Controller
{
    public function index(Request $request)
    {
        // Clinical users should manage reusable doctor files in the dedicated library.
        if ($request->user()?->can('access-clinical') && Route::has('clinical.doctor-resources.index')) {
            return redirect()->route('clinical.doctor-resources.index');
        }

        // Búsqueda en el servidor por nombre (antes filtraba solo la página cargada). Son los
        // archivos del propio usuario y StoredFile no tiene índice de Scout: LIKE escapado.
        // Un parámetro mal formado (?search[]=x) no debe dar 500: solo se acepta texto.
        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';
        $search = mb_strlen($search, 'UTF-8') >= 2 ? mb_substr($search, 0, 100, 'UTF-8') : '';

        $files = StoredFile::query()
            ->where('uploaded_by_user_id', $request->user()->id)
            ->when($search !== '', function ($q) use ($search) {
                $q->where('original_name', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%');
            })
            // Hide files stored in module-specific folders even if legacy rows don't have FK links.
            ->where('path', 'not like', 'clinical-results/%')
            ->where('path', 'not like', 'doctor-resources/%')
            // Exclude files managed by other modules (clinical results, doctor resources).
            // Those have dedicated UIs, and mixing them here confuses users.
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('clinical_results')
                    ->whereColumn('clinical_results.file_id', 'stored_files.id');
            })
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('doctor_resources')
                    ->whereColumn('doctor_resources.file_id', 'stored_files.id');
            })
            ->latest()
            ->paginate(15)
            ->withQueryString()
            ->through(fn (StoredFile $file) => $file->toArrayForUi());

        return Inertia::render('Files/Index', [
            'files' => $files,
            'filters' => ['search' => $search],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:51200'], // 50MB
        ]);

        $uploaded = $validated['file'];

        $disk = 'public';
        $path = $uploaded->store('uploads', $disk);

        $stored = StoredFile::create([
            'uploaded_by_user_id' => $request->user()->id,
            'disk' => $disk,
            'path' => $path,
            'original_name' => $uploaded->getClientOriginalName(),
            'mime_type' => $uploaded->getClientMimeType(),
            'size_bytes' => $uploaded->getSize(),
        ]);

        return redirect()->route('files.index')->with('flash', [
            'type' => 'success',
            'message' => 'File uploaded successfully.',
            'file' => $stored->toArrayForUi(),
        ]);
    }

    public function show(Request $request, StoredFile $storedFile)
    {
        abort_unless($storedFile->uploaded_by_user_id === $request->user()->id, 403);

        return response()->json($storedFile->toArrayForUi());
    }

    public function download(Request $request, StoredFile $storedFile, DoctorResourceFileAccess $access)
    {
        // Además de quien lo subió: el paciente al que el médico le compartió el recurso (botón «Descargar» del
        // portal) y quien puede ver ese recurso o ese expediente. Ver y borrar siguen siendo solo de quien lo subió.
        abort_unless($access->canAccessFile($request->user(), $storedFile), 403);

        return Storage::disk($storedFile->disk)->download($storedFile->path, $storedFile->original_name);
    }

    public function destroy(Request $request, StoredFile $storedFile)
    {
        abort_unless($storedFile->uploaded_by_user_id === $request->user()->id, 403);

        // 1. Borrar archivo del disco (Storage)
        if (Storage::disk($storedFile->disk)->exists($storedFile->path)) {
            Storage::disk($storedFile->disk)->delete($storedFile->path);
        }

        // 2. Borrar registro de BD
        $storedFile->delete();

        return redirect()->route('files.index')->with('flash', [
            'type' => 'success',
            'message' => 'Archivo eliminado correctamente.',
        ]);
    }
}
