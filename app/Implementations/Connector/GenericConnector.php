<?php

namespace App\Implementations\Connector;

use App\interfaces\ConnectorInterface;

class GenericConnector implements ConnectorInterface {
    protected $loginUrl;

    public function __construct(string $loginUrl) {
        $this->loginUrl = $loginUrl;
    }

    public function getLoginUrl($clientId = null): ?string {
        return $this->loginUrl;
    }

    public function getPdfLink(): ?string {
        return null;
    }
}
