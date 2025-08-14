<?php

namespace app\interfaces;

interface ConnectorInterface {
    public function getLoginUrl($clientId = null): ?string;
    public function getPdfLink(): ?string;
}
