<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ReadNseFnoMembershipAction;
use App\Enums\NseFileEnum;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;
use RuntimeException;

class NseFilesController extends Controller
{
    public function index(Request $request): Response
    {
        $date = (new Carbon($request->date ?? now()->format('Y-m-d')))->format('Y-m-d');
        $directoryName = 'uploads/'.$date.'/';
        $files = Storage::disk('local')->files($directoryName);

        return inertia('Admin/NseFiles/Index', [
            'files' => $files,
            'fileNames' => NseFileEnum::resolveDisplayableValueList(),
            'selectedDate' => $date,
        ]);
    }

    public function create(Request $request): Response
    {
        $validated = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $maxBytes = UploadedFile::getMaxFilesize();

        return inertia('Admin/NseFiles/Create', [
            'fileNames' => NseFileEnum::resolveDisplayableValueList(),
            'selectedDate' => $validated['date'] ?? now()->toDateString(),
            'uploadLimit' => $maxBytes === PHP_INT_MAX ? null : [
                'bytes' => $maxBytes,
                'label' => Number::fileSize($maxBytes, maxPrecision: 2),
            ],
        ]);
    }

    public function store(Request $request, ReadNseFnoMembershipAction $readFno): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:csv'],
            'filename' => ['required', 'string', Rule::enum(NseFileEnum::class)],
            'date' => ['required', 'date'],
        ]);

        $date = Carbon::parse($request->date)->toDateString();
        $file = $request->file('file');
        $message = 'NSE File uploaded successfully';
        if ($request->filename === NseFileEnum::Fno->value) {
            try {
                $sourceDate = $this->storeFnoFile($file, $date, $readFno);
            } catch (RuntimeException $exception) {
                throw ValidationException::withMessages(['file' => $exception->getMessage()]);
            }
            $message = $sourceDate < $date
                ? "Provisional F&O file dated {$sourceDate} uploaded for {$date}."
                : "F&O file for {$date} uploaded.";
            $message .= ' Run the F&O membership step to apply it.';
        } else {
            $file->storeAs("uploads/{$date}/{$request->filename}.csv");
        }

        return redirect()->to('/admin/nse-files?date='.$date)->with('success', $message);
    }

    private function storeFnoFile(UploadedFile $file, string $date, ReadNseFnoMembershipAction $readFno): string
    {
        $disk = Storage::disk('local');
        $pendingPath = $file->store('uploads/.pending', 'local');
        if ($pendingPath === false) {
            throw new RuntimeException('The F&O upload could not be saved.');
        }

        try {
            $membership = $readFno->execute($disk->path($pendingPath), $date);
            if (! $disk->move($pendingPath, "uploads/{$date}/fno.csv")) {
                throw new RuntimeException('The F&O upload could not be saved.');
            }

            return $membership['trade_date'];
        } finally {
            $disk->delete($pendingPath);
        }
    }
}
