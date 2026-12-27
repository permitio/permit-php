<?php

declare(strict_types=1);

namespace Permit\Tests\Support;

/** A certificate for 127.0.0.1 that signs itself, so that no system trusts it. */
final class Certificate
{
    /** Returns a new certificate with this name and its key, in the PEM format. */
    public static function create(string $name = 'stub'): string
    {
        $config = tmpfile();
        if ($config === false) {
            throw new \RuntimeException('There is no file for the settings of the certificate.');
        }
        fwrite($config, "[req]\ndistinguished_name = name\n[name]\n[extensions]\n"
            . "subjectAltName = IP:127.0.0.1\n");
        $options = [
            'config' => stream_get_meta_data($config)['uri'] ?? '',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            // PHP 8.3 refuses to make any key without a length. The curve decides the real one.
            'private_key_bits' => 384,
            'curve_name' => 'prime256v1',
            'digest_alg' => 'sha256',
            'x509_extensions' => 'extensions',
        ];
        $key = openssl_pkey_new($options);
        $request = $key === false
            ? false
            : openssl_csr_new(['commonName' => $name], $key, $options);
        if (
            !$key instanceof \OpenSSLAsymmetricKey
            || !$request instanceof \OpenSSLCertificateSigningRequest
        ) {
            throw new \RuntimeException('OpenSSL made no key and no request for a certificate.');
        }
        $certificate = openssl_csr_sign($request, null, $key, 1, $options);
        if (
            $certificate === false
            || !openssl_x509_export($certificate, $certificateText)
            || !openssl_pkey_export($key, $keyText, null, $options)
            || !\is_string($certificateText)
            || !\is_string($keyText)
        ) {
            throw new \RuntimeException('OpenSSL did not sign the certificate.');
        }

        return $certificateText . $keyText;
    }
}
