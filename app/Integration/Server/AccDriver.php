<?php

declare(strict_types=1);

namespace App\Integration\Server;

use App\Integration\Server\Data\AccCatalog;
use App\Integration\Server\Data\AccConfig;
use App\Integration\Server\Data\Catalog;
use App\Integration\Server\Data\ConfigPlan;
use App\Integration\Server\Data\ConfigSnapshot;
use App\Integration\Server\Data\EditableConfig;
use App\Integration\Server\Data\LiveSnapshot;
use App\Integration\Server\Data\OperationResult;
use App\Integration\Server\Data\ServerSecrets;
use App\Integration\Server\Log\SessionType;

class AccDriver extends GameAgentDriver implements AccServerDriver, ServerDriver
{
    protected function label(): string
    {
        return 'acc_agent';
    }

    public function live(): LiveSnapshot
    {
        $data = $this->read('live', '/api/server/live');

        return new LiveSnapshot(
            (bool) ($data['running'] ?? false),
            (int) ($data['players'] ?? 0),
            $this->liveDrivers($data),
            is_string($data['session'] ?? null) ? SessionType::tryFrom($data['session']) : null,
            is_string($data['phase'] ?? null) ? $data['phase'] : null,
        );
    }

    public function accCatalog(): AccCatalog
    {
        return AccCatalog::fromMetadata($this->read('catalog', '/api/metadata'));
    }

    public function accConfig(): AccConfig
    {
        $form = $this->read('config', '/api/config')['form'] ?? null;

        if (! is_array($form)) {
            throw $this->failure('config', 'invalid response');
        }

        return AccConfig::fromForm($form);
    }

    /**
     * @throws ServerDriverException when the agent rejects the form or cannot be reached
     */
    public function applyAcc(AccConfig $config): OperationResult
    {
        $this->formSecrets = $config->password === '' ? [] : [$config->password];

        $response = $this->send('apply', 'POST', '/api/server/apply', [], ['form' => $config->toForm()], false, self::APPLY_TIMEOUT);

        return $this->operationResult('apply', 'applied', $response);
    }

    public function catalog(): Catalog
    {
        throw $this->unsupported('catalog', 'accCatalog');
    }

    public function currentConfig(): ConfigSnapshot
    {
        throw $this->unsupported('config', 'accConfig');
    }

    public function editableConfig(): EditableConfig
    {
        throw $this->unsupported('config', 'accConfig');
    }

    public function apply(ConfigPlan $plan, ?ServerSecrets $secrets = null): OperationResult
    {
        throw $this->unsupported('apply', 'applyAcc');
    }

    public function sendChat(string $message): OperationResult
    {
        return new OperationResult(false, "{$this->label()} chat: not supported");
    }

    private function unsupported(string $operation, string $instead): ServerDriverException
    {
        return $this->failure($operation, "the EVO configuration does not apply to ACC, use {$instead}()");
    }
}
