<?php

namespace App\Http\Controllers;

use App\Services\AnnualArchiveService;
use Illuminate\Http\Request;
use RuntimeException;

class AdminAnnualArchiveController extends Controller
{
    public function index(AnnualArchiveService $archives)
    {
        return view('admin.archives.index', [
            'archives' => $archives->allArchives(),
            'graceDays' => AnnualArchiveService::GRACE_DAYS,
        ]);
    }

    public function download(Request $request, int $year, AnnualArchiveService $archives)
    {
        try {
            $download = $archives->generateDownload($year, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response()
            ->download($download['path'], $download['filename'], [
                'Content-Type' => 'application/zip',
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
            ])
            ->deleteFileAfterSend(true);
    }

    public function confirm(Request $request, int $year, AnnualArchiveService $archives)
    {
        $request->validate([
            'archive_checked' => ['accepted'],
            'confirmation_year' => ['required', 'integer', 'in:' . $year],
        ], [
            'archive_checked.accepted' => 'Centang pernyataan bahwa arsip sudah diperiksa dan tersimpan aman.',
            'confirmation_year.in' => "Ketik tahun {$year} untuk mengonfirmasi.",
        ]);

        try {
            $archives->confirm($year, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'ok',
            "Arsip {$year} dikonfirmasi. Data lama disembunyikan dan akan dihapus permanen setelah "
                . AnnualArchiveService::GRACE_DAYS
                . ' hari bila tidak dipulihkan.'
        );
    }

    public function restore(Request $request, int $year, AnnualArchiveService $archives)
    {
        try {
            $archives->restore($year, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', "Data tahun {$year} dipulihkan dari masa tenggang penghapusan.");
    }
}
