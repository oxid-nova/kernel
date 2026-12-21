<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use OxidNova\KernelContracts\Api\ApiOperation;
use OxidNova\KernelContracts\Api\ApiRequest;
use OxidNova\KernelContracts\Api\ApiResult;

/**
 * The adapter of "getProduct" of a module that has one product.
 */
final class ProductStub implements ApiOperation
{
    public function handle(ApiRequest $request): ApiResult
    {
        $sku = $request->path('sku');
        if ($request->query('view') !== null) {
            return ApiResult::badRequest('The module does not know the parameter "view".');
        }
        if ($sku !== 'KNOWN-1') {
            return ApiResult::notFound();
        }

        return ApiResult::found(['sku' => $sku, 'name' => ['en' => 'Known product'], 'active' => true]);
    }
}
