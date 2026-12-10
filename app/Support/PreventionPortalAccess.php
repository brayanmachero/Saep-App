<?php

namespace App\Support;

use App\Models\User;

class PreventionPortalAccess
{
    public static function allows(?User $user, string $action = 'ver'): bool
    {
        if (! $user?->activo) {
            return false;
        }
        if ($user->esSuperAdmin()) {
            return true;
        }
        $editors = array_map('strtolower', config('prevention_portal.editors', []));
        if (in_array(strtolower(trim($user->email)), $editors, true)) {
            return true;
        }

        return $user->tieneAcceso('publicaciones_prevencion', 'puede_'.$action);
    }

    public static function videoEmbed(?string $url): ?string
    {
        if (! $url) {
            return null;
        }$parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https') {
            return null;
        }
        $host = strtolower($parts['host'] ?? '');
        $path = trim($parts['path'] ?? '', '/');
        $id = null;
        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            parse_str($parts['query'] ?? '', $query);
            $id = $query['v'] ?? null;
            if (preg_match('~^(?:shorts|embed)/([A-Za-z0-9_-]{11})$~', $path, $m)) {
                $id = $m[1];
            }
        } elseif ($host === 'youtu.be') {
            $id = $path;
        }
        if (is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
            return 'https://www.youtube-nocookie.com/embed/'.$id;
        }
        if (in_array($host, ['vimeo.com', 'www.vimeo.com'], true) && preg_match('/^\d+$/', $path)) {
            return 'https://player.vimeo.com/video/'.$path;
        }

        return null;
    }
}
