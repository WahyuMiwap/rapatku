<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Pembuat PDF rekap arsip tanpa paket tambahan.
 *
 * Tanda tangan dan foto dokumentasi ditanam langsung ke PDF. Layanan ini
 * tidak menghasilkan file gambar terpisah untuk dimasukkan ke ZIP arsip.
 */
final class ArchivePdfService
{
    private const PAGE_WIDTH = 595;

    private const PAGE_HEIGHT = 842;

    private const MARGIN = 36;

    /** @var array<int, array{content: string, images: array<int, string>}> */
    private array $pages = [];

    /** @var array<string, array{data: string, width: int, height: int}> */
    private array $images = [];

    private string $content = '';

    /** @var array<int, string> */
    private array $pageImages = [];

    private float $y = 0;

    private int $imageSequence = 0;

    public function render(Event $event, Collection $attendees, Collection $photos): string
    {
        $this->pages = [];
        $this->images = [];
        $this->imageSequence = 0;
        $this->newPage();

        $this->drawHeader($event, $attendees->count());
        $this->drawAttendeeTable($attendees);
        $this->drawSignatories($event);
        $this->drawPhotos($event, $photos);
        $this->finishPage();

        return $this->buildPdf();
    }

    private function drawHeader(Event $event, int $attendeeCount): void
    {
        $this->text('BADAN NARKOTIKA NASIONAL REPUBLIK INDONESIA', self::PAGE_WIDTH / 2, $this->y, 13, true, 'center');
        $this->y -= 16;
        $this->text('KOTA SURABAYA', self::PAGE_WIDTH / 2, $this->y, 12, true, 'center');
        $this->y -= 14;
        $this->text('Jalan Ngagel Madya V / 22, Barata Jaya, Gubeng, Surabaya', self::PAGE_WIDTH / 2, $this->y, 8, false, 'center');
        $this->y -= 10;
        $this->line(self::MARGIN, $this->y, self::PAGE_WIDTH - self::MARGIN, $this->y, 2);
        $this->y -= 4;
        $this->line(self::MARGIN, $this->y, self::PAGE_WIDTH - self::MARGIN, $this->y, 0.7);
        $this->y -= 28;

        $this->text('DAFTAR HADIR', self::PAGE_WIDTH / 2, $this->y, 15, true, 'center');
        $this->y -= 19;
        foreach ($this->wrap($event->title, 86) as $line) {
            $this->text(mb_strtoupper($line), self::PAGE_WIDTH / 2, $this->y, 10, true, 'center');
            $this->y -= 13;
        }

        $date = $event->event_date
            ? $this->indonesianDate($event->event_date)
            : '-';
        $meta = "Tanggal: {$date}  |  Kategori: " . ($event->category ?: '-')
            . "  |  Total hadir: {$attendeeCount} orang";
        $this->text($meta, self::PAGE_WIDTH / 2, $this->y, 8.5, false, 'center');
        $this->y -= 22;
    }

    private function drawAttendeeTable(Collection $attendees): void
    {
        $columns = [
            ['label' => 'No', 'width' => 28],
            ['label' => 'Nama Lengkap', 'width' => 138],
            ['label' => 'Jabatan / Instansi', 'width' => 142],
            ['label' => 'No. Telp', 'width' => 82],
            ['label' => 'L/P', 'width' => 30],
            ['label' => 'Tanda Tangan', 'width' => 103],
        ];

        $this->drawTableHeader($columns);

        if ($attendees->isEmpty()) {
            $this->ensureSpace(34);
            $this->rect(self::MARGIN, $this->y - 28, self::PAGE_WIDTH - (self::MARGIN * 2), 28);
            $this->text('Belum ada peserta yang hadir.', self::PAGE_WIDTH / 2, $this->y - 18, 9, false, 'center');
            $this->y -= 28;

            return;
        }

        foreach ($attendees->values() as $index => $attendee) {
            if ($this->y < 92) {
                $this->newPage();
                $this->text('DAFTAR HADIR (LANJUTAN)', self::PAGE_WIDTH / 2, $this->y, 12, true, 'center');
                $this->y -= 24;
                $this->drawTableHeader($columns);
            }

            $rowHeight = 42;
            $top = $this->y;
            $bottom = $top - $rowHeight;
            $x = self::MARGIN;

            foreach ($columns as $column) {
                $this->rect($x, $bottom, $column['width'], $rowHeight);
                $x += $column['width'];
            }

            $this->text((string) ($index + 1), self::MARGIN + 14, $top - 25, 8.5, false, 'center');

            $nameLines = array_slice($this->wrap($attendee->nama, 30), 0, 2);
            foreach ($nameLines as $lineIndex => $line) {
                $this->text($line, self::MARGIN + 34, $top - 16 - ($lineIndex * 11), 8.5, $lineIndex === 0);
            }

            $role = trim(implode(' - ', array_filter([
                $attendee->jabatan,
                $attendee->kategori_instansi === 'internal'
                    ? $attendee->divisi
                    : $attendee->nama_instansi,
            ]))) ?: '-';
            $roleLines = array_slice($this->wrap($role, 31), 0, 2);
            foreach ($roleLines as $lineIndex => $line) {
                $this->text($line, self::MARGIN + 172, $top - 16 - ($lineIndex * 11), 8);
            }

            $this->text($attendee->no_telp ?: '-', self::MARGIN + 314, $top - 25, 7.8);
            $this->text($attendee->jenis_kelamin ?: '-', self::MARGIN + 402, $top - 25, 8.5, false, 'center');

            $signature = $this->signatureImage($attendee->signature_path);
            if ($signature !== null) {
                $this->drawImage($signature, self::MARGIN + 423, $bottom + 4, 95, 34);
            } else {
                $this->text('-', self::MARGIN + 471, $top - 25, 9, false, 'center');
            }

            $this->y = $bottom;
        }
    }

    private function drawTableHeader(array $columns): void
    {
        $height = 24;
        $top = $this->y;
        $bottom = $top - $height;
        $x = self::MARGIN;

        foreach ($columns as $column) {
            $this->rect($x, $bottom, $column['width'], $height, true);
            $this->text(
                $column['label'],
                $x + ($column['width'] / 2),
                $bottom + 9,
                8,
                true,
                'center'
            );
            $x += $column['width'];
        }

        $this->y = $bottom;
    }

    private function drawSignatories(Event $event): void
    {
        $blocks = array_values(array_filter([
            [
                'label' => 'Mengetahui',
                'name' => $event->nama_mengetahui,
                'role' => $event->jabatan_mengetahui,
                'nip' => $event->nip_mengetahui,
            ],
            [
                'label' => 'Pembuat Daftar Hadir',
                'name' => $event->nama_pembuat,
                'role' => $event->jabatan_pembuat,
                'nip' => $event->nip_pembuat,
            ],
            [
                'label' => 'Penandatangan',
                'name' => $event->nama_penandatangan,
                'role' => $event->jabatan_penandatangan,
                'nip' => $event->nip_penandatangan,
            ],
        ], fn (array $block) => ! empty($block['name'])));

        if ($blocks === []) {
            return;
        }

        $this->ensureSpace(132);
        $this->y -= 30;
        $columnWidth = (self::PAGE_WIDTH - (self::MARGIN * 2)) / min(2, count($blocks));

        foreach ($blocks as $index => $block) {
            if ($index > 0 && $index % 2 === 0) {
                $this->y -= 104;
                $this->ensureSpace(104);
            }

            $center = self::MARGIN + ($columnWidth * ($index % 2)) + ($columnWidth / 2);
            $top = $this->y;
            $this->text($block['label'] . ',', $center, $top, 9, false, 'center');
            if (! empty($block['role'])) {
                $this->text($block['role'], $center, $top - 13, 8.5, false, 'center');
            }
            $this->text($block['name'], $center, $top - 72, 9, true, 'center');
            if (! empty($block['nip'])) {
                $this->text('NIP/NRP. ' . $block['nip'], $center, $top - 85, 8, false, 'center');
            }
        }

        $this->y -= 104;
    }

    private function drawPhotos(Event $event, Collection $photos): void
    {
        if ($photos->isEmpty()) {
            return;
        }

        $this->newPage();
        $this->text('LAMPIRAN DOKUMENTASI', self::PAGE_WIDTH / 2, $this->y, 14, true, 'center');
        $this->y -= 20;
        foreach ($this->wrap($event->title, 86) as $line) {
            $this->text($line, self::PAGE_WIDTH / 2, $this->y, 9.5, true, 'center');
            $this->y -= 13;
        }
        $this->y -= 10;

        foreach ($photos->values() as $index => $photo) {
            if ($this->y < 330) {
                $this->newPage();
                $this->text('LAMPIRAN DOKUMENTASI (LANJUTAN)', self::PAGE_WIDTH / 2, $this->y, 12, true, 'center');
                $this->y -= 28;
            }

            $image = $this->photoImage($photo->path);
            if ($image === null) {
                continue;
            }

            $boxWidth = self::PAGE_WIDTH - (self::MARGIN * 2);
            $boxHeight = 285;
            $this->drawImage($image, self::MARGIN, $this->y - $boxHeight, $boxWidth, $boxHeight);
            $this->y -= $boxHeight + 16;
            $caption = 'Foto ' . ($index + 1) . ($photo->original_name ? ' - ' . $photo->original_name : '');
            $this->text($caption, self::PAGE_WIDTH / 2, $this->y, 8.5, false, 'center');
            $this->y -= 28;
        }
    }

    private function signatureImage(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return $this->registerImage(Storage::disk('local')->get($path), 420, 180);
    }

    private function photoImage(?string $path): ?string
    {
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return $this->registerImage(Storage::disk('public')->get($path), 1100, 800);
    }

    private function registerImage(?string $raw, int $maxWidth, int $maxHeight): ?string
    {
        if (! $raw || ! extension_loaded('gd')) {
            return null;
        }

        $source = @imagecreatefromstring($raw);
        if ($source === false) {
            return null;
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(1, $maxWidth / $sourceWidth, $maxHeight / $sourceHeight);
        $width = max(1, (int) round($sourceWidth * $scale));
        $height = max(1, (int) round($sourceHeight * $scale));

        $canvas = imagecreatetruecolor($width, $height);
        if ($canvas === false) {
            return null;
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $width, $height, $white);
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

        ob_start();
        $encoded = imagejpeg($canvas, null, 86);
        $jpeg = ob_get_clean();

        if (! $encoded || ! is_string($jpeg) || $jpeg === '') {
            return null;
        }

        $name = 'Im' . (++$this->imageSequence);
        $this->images[$name] = [
            'data' => $jpeg,
            'width' => $width,
            'height' => $height,
        ];

        return $name;
    }

    private function drawImage(string $name, float $x, float $y, float $boxWidth, float $boxHeight): void
    {
        $image = $this->images[$name];
        $scale = min($boxWidth / $image['width'], $boxHeight / $image['height']);
        $width = $image['width'] * $scale;
        $height = $image['height'] * $scale;
        $drawX = $x + (($boxWidth - $width) / 2);
        $drawY = $y + (($boxHeight - $height) / 2);

        $this->pageImages[] = $name;
        $this->content .= sprintf(
            "q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q\n",
            $width,
            $height,
            $drawX,
            $drawY,
            $name
        );
    }

    private function newPage(): void
    {
        if ($this->content !== '') {
            $this->finishPage();
        }

        $this->content = '';
        $this->pageImages = [];
        $this->y = self::PAGE_HEIGHT - 42;
    }

    private function finishPage(): void
    {
        if ($this->content === '') {
            return;
        }

        $pageNumber = count($this->pages) + 1;
        $footer = 'Arsip Rapatku BNN Kota Surabaya - halaman ' . $pageNumber;
        $this->text($footer, self::PAGE_WIDTH / 2, 24, 7.5, false, 'center');
        $this->pages[] = [
            'content' => $this->content,
            'images' => array_values(array_unique($this->pageImages)),
        ];
        $this->content = '';
        $this->pageImages = [];
    }

    private function ensureSpace(float $height): void
    {
        if ($this->y - $height < 48) {
            $this->newPage();
        }
    }

    private function text(
        string $text,
        float $x,
        float $y,
        float $size = 9,
        bool $bold = false,
        string $align = 'left'
    ): void {
        $encoded = $this->encodeText($text);
        if ($align === 'center') {
            $x -= $this->textWidth($text, $size, $bold) / 2;
        } elseif ($align === 'right') {
            $x -= $this->textWidth($text, $size, $bold);
        }

        $font = $bold ? 'F2' : 'F1';
        $this->content .= sprintf(
            "BT /%s %.2F Tf 0 0 0 rg %.2F %.2F Td (%s) Tj ET\n",
            $font,
            $size,
            $x,
            $y,
            $this->escapePdfText($encoded)
        );
    }

    private function textWidth(string $text, float $size, bool $bold): float
    {
        return mb_strlen($text) * $size * ($bold ? 0.56 : 0.52);
    }

    private function line(float $x1, float $y1, float $x2, float $y2, float $width): void
    {
        $this->content .= sprintf(
            "%.2F w 0 0 0 RG %.2F %.2F m %.2F %.2F l S\n",
            $width,
            $x1,
            $y1,
            $x2,
            $y2
        );
    }

    private function rect(float $x, float $y, float $width, float $height, bool $fill = false): void
    {
        if ($fill) {
            $this->content .= sprintf(
                "0.93 0.95 0.98 rg %.2F %.2F %.2F %.2F re f\n",
                $x,
                $y,
                $width,
                $height
            );
        }

        $this->content .= sprintf(
            "0.45 w 0.25 0.25 0.25 RG %.2F %.2F %.2F %.2F re S\n",
            $x,
            $y,
            $width,
            $height
        );
    }

    /** @return array<int, string> */
    private function wrap(string $text, int $characters): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        if ($text === '') {
            return ['-'];
        }

        $lines = [];
        $current = '';
        foreach (explode(' ', $text) as $word) {
            while (mb_strlen($word) > $characters) {
                if ($current !== '') {
                    $lines[] = $current;
                    $current = '';
                }
                $lines[] = mb_substr($word, 0, $characters);
                $word = mb_substr($word, $characters);
            }

            $candidate = $current === '' ? $word : $current . ' ' . $word;
            if (mb_strlen($candidate) <= $characters) {
                $current = $candidate;
            } else {
                $lines[] = $current;
                $current = $word;
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    private function indonesianDate($date): string
    {
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return $date->format('j') . ' ' . $months[(int) $date->format('n')] . ' ' . $date->format('Y');
    }

    private function encodeText(string $text): string
    {
        $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);

        return $encoded === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) : $encoded;
    }

    private function escapePdfText(string $text): string
    {
        return str_replace(
            ['\\', '(', ')', "\r", "\n"],
            ['\\\\', '\\(', '\\)', ' ', ' '],
            $text
        );
    }

    private function buildPdf(): string
    {
        $objects = [];
        $pageObjectIds = [];
        $nextId = 5;

        $imageObjectIds = [];
        foreach ($this->images as $name => $image) {
            $imageObjectIds[$name] = $nextId++;
            $objects[$imageObjectIds[$name]] =
                "<< /Type /XObject /Subtype /Image /Width {$image['width']} /Height {$image['height']} "
                . "/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length "
                . strlen($image['data']) . " >>\nstream\n" . $image['data'] . "\nendstream";
        }

        foreach ($this->pages as $page) {
            $contentId = $nextId++;
            $pageId = $nextId++;
            $pageObjectIds[] = $pageId;

            $xObjects = '';
            foreach ($page['images'] as $name) {
                $xObjects .= "/{$name} {$imageObjectIds[$name]} 0 R ";
            }

            $objects[$contentId] =
                '<< /Length ' . strlen($page['content']) . " >>\nstream\n"
                . $page['content'] . 'endstream';
            $objects[$pageId] =
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '
                . self::PAGE_WIDTH . ' ' . self::PAGE_HEIGHT . '] '
                . '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> '
                . '/XObject << ' . $xObjects . '>> >> '
                . "/Contents {$contentId} 0 R >>";
        }

        $kids = implode(' ', array_map(fn (int $id) => "{$id} 0 R", $pageObjectIds));
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = "<< /Type /Pages /Kids [{$kids}] /Count " . count($pageObjectIds) . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];

        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($id = 1; $id <= $maxId; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }
        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\n"
            . "startxref\n{$xref}\n%%EOF";

        return $pdf;
    }
}
