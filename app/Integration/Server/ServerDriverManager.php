<?php

declare(strict_types=1);

namespace App\Integration\Server;

use App\Enums\ServerDriverType;
use App\Models\Server;

class ServerDriverManager
{
    public function for(Server $server): ServerDriver
    {
        return match ($server->driver) {
            ServerDriverType::Fake => new FakeDriver,
            ServerDriverType::ZinoPanel => $this->zinoPanel($server),
            ServerDriverType::AccAgent => $this->accAgent($server),
        };
    }

    private function zinoPanel(Server $server): ZinoPanelDriver
    {
        [$url, $token] = $this->endpoint($server, 'zino_panel');

        return new ZinoPanelDriver($server, $url, $token, new ServerCircuitBreaker);
    }

    private function accAgent(Server $server): AccDriver
    {
        [$url, $token] = $this->endpoint($server, 'acc_agent');

        return new AccDriver($server, $url, $token, new ServerCircuitBreaker);
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    private function endpoint(Server $server, string $label): array
    {
        $entry = $server->credentials_ref === null ? null : config("servers.{$server->credentials_ref}");

        if (! is_array($entry)) {
            throw new ServerDriverException("{$label}: no hay entrada de config/servers.php para el servidor {$server->slug}");
        }

        $url = $entry['url'] ?? null;
        $url = is_string($url) && $url !== '' ? $url : $server->base_url;

        if (! is_string($url) || $url === '') {
            throw new ServerDriverException("{$label}: el servidor {$server->slug} no tiene url configurada");
        }

        return [$url, isset($entry['token']) ? (string) $entry['token'] : null];
    }
}
