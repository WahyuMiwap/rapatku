<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\QrTokenService;

class EventController extends Controller
{
    public function __construct(
        protected QrTokenService $qrTokenService
    ) {}

    /** Halaman proyektor (route admin, harus login). */
    public function display(Event $event)
    {
        $event->closeIfExpired();

        $qrUrl = '';
        if ($event->is_active) {
            $token = $this->qrTokenService->currentToken($event);
            $qrUrl = $token ? $this->qrTokenService->qrUrl($event, $token) : '';
        } else {
            $this->qrTokenService->invalidateTokens($event);
        }

        $count = $event->attendees()->count();

        return view('event.display', [
            'event' => $event,
            'qrUrl' => $qrUrl,
            'count' => $count,
        ]);
    }

    public function qrUrl(Event $event, string $token): string
    {
        return $this->qrTokenService->qrUrl($event, $token);
    }

    public function currentToken(Event $event): string
    {
        return $this->qrTokenService->currentToken($event);
    }

    public function tokenValid(Event $event, ?string $token): bool
    {
        return $this->qrTokenService->isTokenValid($event, $token);
    }
}
