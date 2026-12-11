<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnnualArchive extends Model
{
    public const STATUS_READY = 'ready';

    public const STATUS_DOWNLOADED = 'downloaded';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_PURGED = 'purged';

    protected $fillable = [
        'year',
        'status',
        'event_ids',
        'event_count',
        'attendee_count',
        'checksum',
        'file_size',
        'downloaded_by',
        'downloaded_at',
        'confirmed_by',
        'confirmed_at',
        'purge_after',
        'purged_at',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'event_ids' => 'array',
            'event_count' => 'integer',
            'attendee_count' => 'integer',
            'file_size' => 'integer',
            'downloaded_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'purge_after' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    public function downloadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'downloaded_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_READY => 'Siap diunduh',
            self::STATUS_DOWNLOADED => 'Sudah diunduh, menunggu konfirmasi',
            self::STATUS_CONFIRMED => 'Masa tenggang sebelum dihapus',
            self::STATUS_PURGED => 'Sudah dihapus permanen',
            default => ucfirst($this->status),
        };
    }
}
