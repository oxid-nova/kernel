<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use Symfony\Component\HttpFoundation\Request;

/**
 * The client certificate of a request. The web server verifies the certificate against the certificate
 * authority of the deployment and gives its SHA-256 fingerprint in a server variable. A client cannot set
 * a server variable: request headers have the prefix "HTTP_".
 */
final class ClientCertificate
{
    private const string SERVER_VARIABLE = 'TLS_CLIENT_FINGERPRINT';
    private const string PEM = '/-----BEGIN CERTIFICATE-----(.+?)-----END CERTIFICATE-----/s';

    /**
     * @return string|null lower-case hexadecimal fingerprint; null for a request without a certificate
     */
    public static function fingerprintOf(Request $request): ?string
    {
        $fingerprint = $request->server->get(self::SERVER_VARIABLE);

        return is_string($fingerprint) && preg_match('/^[0-9a-f]{64}$/', $fingerprint) === 1 ? $fingerprint : null;
    }

    /**
     * The fingerprint is the SHA-256 hash of the certificate in its binary (DER) form, which a PEM file holds
     * in Base64 between two marker lines.
     *
     * @return string|null null when the file holds no PEM certificate
     */
    public static function fingerprintOfFile(string $file): ?string
    {
        $content = is_file($file) ? (string) file_get_contents($file) : '';
        if (preg_match(self::PEM, $content, $match) !== 1) {
            return null;
        }
        $binary = base64_decode((string) preg_replace('/\s+/', '', $match[1]), true);

        return $binary === false || $binary === '' ? null : hash('sha256', $binary);
    }
}
