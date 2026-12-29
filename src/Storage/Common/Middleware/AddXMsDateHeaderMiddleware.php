<?php

declare(strict_types=1);

namespace AzureOss\Storage\Common\Middleware;

use Psr\Http\Message\RequestInterface;

/**
 * @internal
 */
final class AddXMsDateHeaderMiddleware
{
    /** Format of the `x-ms-date` header, for `gmdate()`. */
    public const DATE_FORMAT = 'D, d M Y H:i:s T';

    public function __invoke(callable $handler): \Closure
    {
        return function (RequestInterface $request, array $options) use ($handler) {
            $request = $request->withHeader('x-ms-date', gmdate(self::DATE_FORMAT, time()));

            return $handler($request, $options);
        };
    }
}
