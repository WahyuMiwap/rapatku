<?php

namespace App\Models;

use App\Services\QrTokenService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Event extends Model
{
    protected $fillable = [
        'uuid', 'slug', 'title', 'event_date', 'category', 'tipe_rapat', 'logo_path', 'is_active', 'auto_close_at', 'archived_at',
        'nama_penandatangan', 'jabatan_penandatangan', 'nip_penandatangan',
        'nama_mengetahui', 'jabatan_mengetahui', 'nip_mengetahui',
        'nama_pembuat', 'jabatan_pembuat', 'nip_pembuat',
    ];

    public function isInternal(): bool
    {
        return ($this->tipe_rapat ?? 'internal') === 'internal';
    }

    public function isEksternal(): bool
    {
        return ($this->tipe_rapat ?? '') === 'eksternal';
    }

    public function scopeNotArchived($query)
    {
        return $query->whereNull('archived_at');
    }

    protected static function booted(): void
    {
        static::creating(function (Event $event) {
            if (empty($event->uuid)) {
                $event->uuid = (string) Str::uuid7();
            }
            if (($event->is_active ?? true) && empty($event->auto_close_at)) {
                $event->auto_close_at = now()->addHours(24);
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
            'event_date' => 'date',
            'is_active' => 'boolean',
            'auto_close_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function isAutoCloseExpired(): bool
    {
        return $this->is_active && $this->auto_close_at !== null && $this->auto_close_at->isPast();
    }

    /**
     * Tutup absensi rapat ini secara otomatis jika sudah melewati batas 24 jam,
     * serta hapus seluruh token QR-nya dari cache.
     */
    public function closeIfExpired(): bool
    {
        if (! $this->isAutoCloseExpired()) {
            return false;
        }

        $this->update(['is_active' => false]);
        app(QrTokenService::class)->invalidateTokens($this);

        try {
            ActivityLog::record('update_event', "Absensi rapat '{$this->title}' ditutup otomatis setelah 24 jam", null, null);
        } catch (\Throwable $e) {
            // Abaikan jika dipanggil dari konteks console tanpa tabel log
        }

        return true;
    }

    /**
     * Tutup semua rapat aktif yang sudah melewati batas auto_close_at.
     */
    public static function closeExpiredEvents(): int
    {
        $expired = static::where('is_active', true)
            ->whereNull('archived_at')
            ->whereNotNull('auto_close_at')
            ->where('auto_close_at', '<=', now())
            ->get();

        $count = 0;
        foreach ($expired as $event) {
            if ($event->closeIfExpired()) {
                $count++;
            }
        }

        return $count;
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(Attendee::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(EventPhoto::class)->orderBy('sort_order');
    }
}
