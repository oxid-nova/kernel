<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use SensitiveParameter;

/**
 * The signature of a request that the platform sends to a merchant application (architecture document,
 * Appendix A, "Hook security"; webhook "eventDelivery" of the public contract).
 */
final readonly class Signature
{
    public const string HEADER = 'X-Platform-Signature';

    /**
     * @param string $key the signing key of the plugin, as the operator got it: the text is the HMAC key
     */
    public static function sign(string $body, #[SensitiveParameter] string $key): string
    {
        return 'sha256=' . hash_hmac('sha256', $body, $key);
    }
}
