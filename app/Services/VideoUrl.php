<?php

namespace App\Services;

class VideoUrl
{
    public function embed(?string $url): ?string
    {
        if (! $url || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }
        $host = strtolower($parts['host'] ?? '');
        $path = trim($parts['path'] ?? '', '/');
        parse_str($parts['query'] ?? '', $query);
        $id = null;
        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            if ($path === 'watch') {
                $id = $query['v'] ?? null;
            } elseif (preg_match('~^(?:embed|shorts)/([A-Za-z0-9_-]{11})$~', $path, $matches)) {
                $id = $matches[1];
            }
        } elseif ($host === 'youtu.be') {
            $id = $path;
        }
        if (is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
            return 'https://www.youtube-nocookie.com/embed/'.$id;
        }
        if (in_array($host, ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'], true) && preg_match('~^(?:video/)?([0-9]+)(?:/([a-zA-Z0-9]+))?$~', $path, $matches)) {
            $params = ['dnt' => '1'];
            $hash = $query['h'] ?? ($matches[2] ?? null);
            if (is_string($hash) && preg_match('/^[a-zA-Z0-9]+$/', $hash)) {
                $params['h'] = $hash;
            }

            return 'https://player.vimeo.com/video/'.$matches[1].'?'.http_build_query($params);
        }

        return null;
    }
}
