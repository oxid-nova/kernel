<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

use RuntimeException;

/**
 * A throwaway client certificate. The key is made for the test and is not kept.
 */
final readonly class Certificate
{
    /**
     * @param string $file PEM file of the certificate
     * @param string $fingerprint SHA-256 of the certificate, as the web server gives it to the kernel
     */
    private function __construct(public string $file, public string $fingerprint)
    {
    }

    public static function selfSigned(string $commonName): self
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $request = $key === false ? false : openssl_csr_new(['commonName' => $commonName], $key);
        $certificate = $key === false || !$request instanceof \OpenSSLCertificateSigningRequest
            ? false
            : openssl_csr_sign($request, null, $key, 1);
        $file = sys_get_temp_dir() . '/oxid-nova-certificate-' . bin2hex(random_bytes(6)) . '.pem';
        if ($certificate === false || !openssl_x509_export_to_file($certificate, $file)) {
            throw new RuntimeException('Cannot make a certificate for the test.');
        }

        return new self($file, (string) openssl_x509_fingerprint($certificate, 'sha256'));
    }
}
