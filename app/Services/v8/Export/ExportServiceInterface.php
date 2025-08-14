<?php

namespace App\Services\v8\Export;

interface ExportServiceInterface
{
    public function parse($request, string $moduleName, int $limit, int $offset): array;
    public function getHeadings(string $moduleName): array;
}
