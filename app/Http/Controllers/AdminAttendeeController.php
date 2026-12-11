<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Attendee;
use App\Models\Event;
use App\Services\SignatureWatermark;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AdminAttendeeController extends Controller
{
    public function update(Request $request, Attendee $attendee)
    {
        $request->merge([
            'no_telp' => Attendee::normalizePhone((string) $request->input('no_telp')),
        ]);

        $validated = $request->validate([
            'kategori_instansi' => ['required', 'in:internal,eksternal'],
            'nama' => ['required', 'string', 'min:3', 'max:100'],
            'divisi' => ['required_if:kategori_instansi,internal', 'nullable', 'string', 'max:100'],
            'nama_instansi' => ['required_if:kategori_instansi,eksternal', 'nullable', 'string', 'max:150'],
            'jabatan' => ['required', 'string', 'max:150'],
            'no_telp' => [
                'required', 'regex:/^628\d{8,12}$/',
                Rule::unique('attendees')->where('event_id', $attendee->event_id)->ignore($attendee->id),
            ],
            'jenis_kelamin' => ['required', 'in:L,P'],
        ], [
            'no_telp.required' => 'Nomor HP/WA wajib diisi.',
            'no_telp.regex' => 'Nomor HP/WA tidak valid, periksa kembali digitnya.',
            'no_telp.unique' => 'Nomor ini sudah tercatat untuk peserta lain pada rapat ini.',
            'nama_instansi.required_if' => 'Asal instansi / lembaga / tempat wajib diisi untuk peserta eksternal.',
            'jabatan.required' => 'Jabatan wajib diisi.',
            'divisi.required_if' => 'Divisi / bidang wajib dipilih untuk peserta internal.',
        ]);

        $attendee->update([
            'kategori_instansi' => $validated['kategori_instansi'],
            'nama' => $validated['nama'],
            'divisi' => $validated['kategori_instansi'] === 'internal' ? ($validated['divisi'] ?? null) : null,
            'nama_instansi' => $validated['kategori_instansi'] === 'eksternal' ? ($validated['nama_instansi'] ?? null) : null,
            'jabatan' => $validated['jabatan'] ?? null,
            'no_telp' => $validated['no_telp'],
            'jenis_kelamin' => $validated['jenis_kelamin'],
        ]);

        $eventTitle = $attendee->event?->title;
        ActivityLog::record(
            'update_attendee',
            "Memperbarui data peserta: {$attendee->nama}" . ($eventTitle ? " pada rapat '{$eventTitle}'" : '')
        );

        return back()->with('ok', 'Data peserta berhasil diperbarui.');
    }

    public function destroy(Attendee $attendee)
    {
        $name = $attendee->nama;
        $eventTitle = $attendee->event?->title;
        Storage::disk('local')->delete($attendee->signature_path);
        $attendee->delete();

        ActivityLog::record(
            'delete_attendee',
            "Menghapus peserta: {$name}" . ($eventTitle ? " dari rapat '{$eventTitle}'" : '')
        );

        return back()->with('ok', 'Data peserta dihapus.');
    }

    public function signature(Request $request, Attendee $attendee, SignatureWatermark $watermark)
    {
        abort_unless(
            $attendee->signature_path && Storage::disk('local')->exists($attendee->signature_path),
            404
        );

        $rawImage = Storage::disk('local')->get($attendee->signature_path);
        abort_if($rawImage === null, 404);

        $accessedAt = LocalTime::now();
        $adminEmail = $request->user()?->email ?: 'admin';
        $png = $watermark->render(
            $rawImage,
            $adminEmail . ' • ' . $accessedAt->format('d M Y H:i') . ' WIB',
            'RAPATKU • BNN KOTA SURABAYA • AKSES TERCATAT'
        );

        abort_if(
            $png === null,
            503,
            'Pratinjau tanda tangan tidak tersedia karena ekstensi GD belum aktif.'
        );

        if ($request->boolean('preview')) {
            $eventTitle = $attendee->event?->title;
            ActivityLog::record(
                'view_signature',
                "Membuka pratinjau tanda tangan peserta: {$attendee->nama}"
                    . ($eventTitle ? " pada rapat '{$eventTitle}'" : '')
            );
        }

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="tanda-tangan-watermark.png"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
