<?php

namespace App\Services\Export;

/**
 * Marks a definition served by its own route, which adds guards the shared `exports/{type}` route lacks (password
 * confirmation, its own rate limit). The shared route answers 404 for it.
 */
interface DedicatedRouteExport extends ExportDefinition {}
