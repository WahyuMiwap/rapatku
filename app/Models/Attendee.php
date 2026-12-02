<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Attendee extends Model
{
    public const RANK_KEPALA = 1;
    public const RANK_KASUBBAG = 2;
    public const RANK_INTERNAL = 3;
    public const RANK_EKSTERNAL = 4;
    public const RANK_UNKNOWN = 999;

    protected $fillable = [
        'uuid', 'event_id', 'employee_id', 'hierarchy_rank', 'kategori_instansi', 'nama', 'divisi', 'nama_instansi', 'jabatan',
        'no_telp', 'jenis_kelamin', 'agree_resume', 'agree_daftar_hadir',
        'signature_path',
    ];

    protected static function booted(): void
    {
        static::creating(function (Attendee $attendee) {
            if (empty($attendee->uuid)) {
                $attendee->uuid = (string) Str::uuid7();
            }
            if ($attendee->hierarchy_rank === null || $attendee->hierarchy_rank === 0) {
                $attendee->hierarchy_rank = self::computeHierarchyRank($attendee);
            }
        });

        static::updating(function (Attendee $attendee) {
            if ($attendee->isDirty(['jabatan', 'kategori_instansi', 'divisi', 'nama'])) {
                $attendee->hierarchy_rank = self::computeHierarchyRank($attendee);
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->where('uuid', $value)
            ->when(is_numeric($value), fn ($q) => $q->orWhere('id', $value))
            ->first() ?? abort(404);
    }

    protected function casts(): array
    {
        return [
            'hierarchy_rank' => 'integer',
            'agree_resume' => 'boolean',
            'agree_daftar_hadir' => 'boolean',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Normalisasi nomor HP ke bentuk kanonis 628xxx (hanya digit):
     * - "0813-5884-5236" -> "6281358845236"
     * - "+62 813 5884 5236" -> "6281358845236"
     * - "81358845236" -> "6281358845236"
     */
    public static function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return preg_replace('/^0+/', '62', $digits) ?? $digits;
        }

        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }

        return $digits;
    }

    /**
     * Hitung urutan hierarki peserta untuk pengurutan lembar cetak / rekap / daftar peserta:
     * Rank 1: Kepala / Ketua BNN Kota Surabaya
     * Rank 2: Kasubbag Umum (Kepala Subbagian Umum)
     * Rank 3: Pegawai & staf internal lainnya
     * Rank 4: Peserta Eksternal
     * Rank 999: Jabatan tak dikenal / kosong
     */
    public static function computeHierarchyRank($attendee, $signatories = null): int
    {
        $jabatanRaw = is_array($attendee) ? ($attendee['jabatan'] ?? '') : ($attendee->jabatan ?? '');
        $namaRaw = is_array($attendee) ? ($attendee['nama'] ?? '') : ($attendee->nama ?? '');
        $divisiRaw = is_array($attendee) ? ($attendee['divisi'] ?? '') : ($attendee->divisi ?? '');
        $kategori = is_array($attendee) ? ($attendee['kategori_instansi'] ?? 'internal') : ($attendee->kategori_instansi ?? 'internal');

        $jabatan = strtolower(trim((string) $jabatanRaw));
        $nama = strtolower(trim((string) $namaRaw));
        $divisi = strtolower(trim((string) $divisiRaw));

        // 1. Cek apakah jabatan kosong / tidak dikenal
        $unknownPatterns = ['-', '--', '---', '?', '???', 'none', 'null', 'unknown', 'tidak ada', 'tidak diketahui', 'tak dikenal'];
        if ($jabatan === '' || in_array($jabatan, $unknownPatterns, true)) {
            return self::RANK_UNKNOWN; // 999
        }

        // 2. Prioritas 1: Kepala BNN
        $isSubInJabatan = (bool) preg_match('/\b(subbag|subbagian|seksi|tim|kasubbag|kasi|katim|urusan)\b/i', $jabatan);
        $isKepalaJabatan = (
            preg_match('/\b(kepala bnn|ketua bnn|ka\.?\s*bnn|ka\.?\s*bnnk|kepala badan|kepala kantor|pimpinan bnn|kepala kota surabaya)\b/i', $jabatan) ||
            preg_match('/^(kepala|ketua|pimpinan|ka bnn)$/i', $jabatan)
        ) && ! $isSubInJabatan;

        if ($isKepalaJabatan) {
            return self::RANK_KEPALA; // 1
        }

        // 3. Prioritas 2: Kasubbag Umum
        $isKasubbagJabatan = preg_match('/\b(kasubbag\s+umum|kasubag\s+umum|kepala\s+sub\s*bagian\s+umum|kepala\s+subbagian\s+umum|kasubbag\s+um|kasubag\s+um)\b/i', $jabatan) ||
                             (preg_match('/^(kasubbag|kasubag)$/i', $jabatan) && preg_match('/^(umum|subbag umum)$/i', $divisi));

        if ($isKasubbagJabatan) {
            return self::RANK_KASUBBAG; // 2
        }

        // 4. Fallback: Cek pencocokan nama terhadap Penandatangan (Signatory) aktif
        if ($signatories === null) {
            try {
                $signatories = Signatory::active()->get();
            } catch (\Throwable $e) {
                $signatories = [];
            }
        }

        if (!empty($signatories)) {
            foreach ($signatories as $sig) {
                $sigJabatan = strtolower(trim($sig->jabatan ?? ''));
                $sigNama = strtolower(trim($sig->nama_lengkap ?? ''));

                // Ambil nama inti (hilangkan gelar umum kepolisian & akademik)
                $cleanSigNama = preg_replace('/\b(kombes|pol|dr|drs|dra|h|hj|sh|si|sik|mhum|mkom|mm|msi|kom|akbp|irjen|brigjen|letkol|mayor|kapten|iptu|ipda|aipda|bripka|brigadir|briptu|bripda)\b|\.|\,/i', '', $sigNama);
                $cleanSigNama = trim(preg_replace('/\s+/', ' ', $cleanSigNama));

                $cleanAttNama = preg_replace('/\b(kombes|pol|dr|drs|dra|h|hj|sh|si|sik|mhum|mkom|mm|msi|kom|akbp|irjen|brigjen|letkol|mayor|kapten|iptu|ipda|aipda|bripka|brigadir|briptu|bripda)\b|\.|\,/i', '', $nama);
                $cleanAttNama = trim(preg_replace('/\s+/', ' ', $cleanAttNama));

                $isNameMatch = false;
                if (!empty($cleanSigNama) && !empty($cleanAttNama)) {
                    if ($cleanSigNama === $cleanAttNama) {
                        $isNameMatch = true;
                    } elseif (str_word_count($cleanAttNama) >= 2 && str_contains($cleanSigNama, $cleanAttNama)) {
                        $isNameMatch = true;
                    } elseif (str_word_count($cleanSigNama) >= 2 && str_contains($cleanAttNama, $cleanSigNama)) {
                        $isNameMatch = true;
                    }
                }

                if ($isNameMatch) {
                    if (preg_match('/\b(kasubbag\s+umum|kasubag\s+umum|subbag\s+umum|subbagian\s+umum)\b/i', $sigJabatan)) {
                        return self::RANK_KASUBBAG; // 2
                    }
                    if (preg_match('/\b(kepala|ketua)\b/i', $sigJabatan) && !preg_match('/\b(subbag|subbagian|seksi|tim|kasubbag|kasi|katim)\b/i', $sigJabatan)) {
                        return self::RANK_KEPALA; // 1
                    }
                }
            }
        }

        // 5. Fallback teks divisi atau nama jika mengandung kata kunci pimpinan
        $allText = "{$divisi} {$nama}";

        $isSub = (bool) preg_match('/\b(subbag|subbagian|seksi|tim|kasubbag|kasi|katim|urusan)\b/i', $divisi);
        $isKepala = preg_match('/\b(kepala bnn|ketua bnn|ka\.?\s*bnn|ka\.?\s*bnnk|kepala badan|kepala kantor|pimpinan bnn|kepala kota surabaya)\b/i', $allText) ||
                    preg_match('/^(kepala|ketua|pimpinan|ka bnn)$/i', $divisi) ||
                    preg_match('/\b(kepala bnn|ketua bnn|ka\.?\s*bnn)\b/i', $nama);

        if ($isKepala && !$isSub) {
            return self::RANK_KEPALA; // 1
        }

        $isKasubbagUmum = preg_match('/\b(kasubbag\s+umum|kasubag\s+umum|kepala\s+sub\s*bagian\s+umum|kepala\s+subbagian\s+umum|kasubbag\s+um|kasubag\s+um)\b/i', $allText);

        if ($isKasubbagUmum) {
            return self::RANK_KASUBBAG; // 2
        }

        // 6. Jika internal
        if ($kategori === 'internal') {
            return self::RANK_INTERNAL; // 3
        }

        // 7. Jika eksternal
        if ($kategori === 'eksternal') {
            return self::RANK_EKSTERNAL; // 4
        }

        return self::RANK_UNKNOWN; // 999
    }

    public static function getHierarchyRank($attendee, $signatories = null): int
    {
        return self::computeHierarchyRank($attendee, $signatories);
    }
}
