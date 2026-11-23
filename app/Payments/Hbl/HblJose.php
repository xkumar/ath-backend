<?php

namespace App\Payments\Hbl;

use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\Encryption\Algorithm\ContentEncryption\A128CBCHS256;
use Jose\Component\Encryption\Algorithm\KeyEncryption\RSAOAEP;
use Jose\Component\Encryption\JWEBuilder;
use Jose\Component\Encryption\JWEDecrypter;
use Jose\Component\Encryption\Serializer\CompactSerializer as JweSerializer;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\PS256;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\JWSVerifier;
use Jose\Component\Signature\Serializer\CompactSerializer as JwsSerializer;
use RuntimeException;

/**
 * The message format of HBL's payment API (2C2P PACO): every request and response is a JWT that is signed (JWS, PS256) and then
 * encrypted (JWE, RSA-OAEP with A128CBC-HS256). Four RSA keys take part:
 *   merchant signing (private)    signs what we send            |  PACO signing (public)     checks what PACO sends
 *   PACO encryption (public)      encrypts what we send         |  merchant decryption (private)  opens what PACO sends
 */
final class HblJose
{
    private const CLOCK_SKEW = 300;

    private JWK $merchantSigning;
    private JWK $merchantDecryption;
    private JWK $pacoEncryption;
    private JWK $pacoSigning;

    /**
     * @param  array{merchant_signing_private_key: string, merchant_decryption_private_key: string, paco_encryption_public_key: string, paco_signing_public_key: string, encryption_key_id: ?string, audience: string, issuer: string, api_key: string}  $c
     */
    public function __construct(private array $c)
    {
        foreach (['merchant_signing_private_key', 'merchant_decryption_private_key', 'paco_encryption_public_key', 'paco_signing_public_key'] as $k) {
            if (blank($c[$k] ?? null)) {
                throw new RuntimeException("The HBL setting \"{$k}\" is empty. Add it to the .env file (see .env.example).");
            }
        }
        $this->merchantSigning = self::key($c['merchant_signing_private_key'], true);
        $this->merchantDecryption = self::key($c['merchant_decryption_private_key'], true);
        $this->pacoEncryption = self::key($c['paco_encryption_public_key'], false);
        $this->pacoSigning = self::key($c['paco_signing_public_key'], false);
    }

    /** A key written as PEM, or as the bare base64 of the key (the way HBL hands them out, often on one line or with "\n" typed in). */
    private static function key(string $text, bool $private): JWK
    {
        $text = trim(str_replace(['\\n', '\\r', "\r"], ["\n", '', ''], $text), " \t\n\"'");
        if (str_contains($text, '-----BEGIN')) {
            return JWKFactory::createFromKey($text);
        }
        $body = preg_replace('/\s+/', '', $text) ?? $text;
        $wrapped = fn (string $type) => "-----BEGIN {$type}-----\n".chunk_split($body, 64, "\n")."-----END {$type}-----";
        foreach ($private ? ['PRIVATE KEY', 'RSA PRIVATE KEY'] : ['PUBLIC KEY', 'RSA PUBLIC KEY'] as $type) {   // PKCS#8 first, then PKCS#1
            $pem = $wrapped($type);
            $ok = $private ? openssl_pkey_get_private($pem) : openssl_pkey_get_public($pem);
            if ($ok !== false) {
                return JWKFactory::createFromKey($pem);
            }
        }
        throw new RuntimeException('An HBL key in the .env file could not be read. Check that it is complete.');
    }

    /** What we send: sign the JSON text, then encrypt the signed token for PACO. */
    public function seal(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $jws = (new JWSBuilder(new AlgorithmManager([new PS256])))->create()->withPayload($json)
            ->addSignature($this->merchantSigning, ['alg' => 'PS256', 'typ' => 'JWT'])->build();
        $signed = (new JwsSerializer)->serialize($jws, 0);

        $header = ['alg' => 'RSA-OAEP', 'enc' => 'A128CBC-HS256', 'typ' => 'JWT'] + (filled($this->c['encryption_key_id'] ?? null) ? ['kid' => $this->c['encryption_key_id']] : []);
        $jwe = (new JWEBuilder(new AlgorithmManager([new RSAOAEP, new A128CBCHS256])))->create()->withPayload($signed)
            ->withSharedProtectedHeader($header)->addRecipient($this->pacoEncryption)->build();

        return (new JweSerializer)->serialize($jwe, 0);
    }

    /** What we receive: open the token, check PACO's signature and (unless told not to) the claims, and give back the claims. @return array<string, mixed> */
    public function open(string $token, bool $checkClaims = true): array
    {
        $algorithms = new AlgorithmManager([new RSAOAEP, new A128CBCHS256]);
        $jwe = (new JweSerializer)->unserialize(trim($token));
        if (($jwe->getSharedProtectedHeaderParameter('alg') ?? null) !== 'RSA-OAEP' || ($jwe->getSharedProtectedHeaderParameter('enc') ?? null) !== 'A128CBC-HS256') {
            throw new RuntimeException('The answer is not encrypted the way HBL does it.');
        }
        if (! (new JWEDecrypter($algorithms))->decryptUsingKey($jwe, $this->merchantDecryption, 0)) {
            throw new RuntimeException('The answer could not be decrypted.');
        }

        $jws = (new JwsSerializer)->unserialize((string) $jwe->getPayload());
        if (($jws->getSignature(0)->getProtectedHeaderParameter('alg') ?? null) !== 'PS256') {
            throw new RuntimeException('The answer is not signed the way HBL does it.');
        }
        if (! (new JWSVerifier(new AlgorithmManager([new PS256])))->verifyWithKey($jws, $this->pacoSigning, 0)) {
            throw new RuntimeException('The answer\'s signature is not HBL\'s.');
        }

        $claims = json_decode((string) $jws->getPayload(), true, 512, JSON_THROW_ON_ERROR);
        if ($checkClaims) {
            $this->check(is_array($claims) ? $claims : []);
        }

        return $claims;
    }

    /** Time (with a few minutes of tolerance), issuer and audience of the token. */
    private function check(array $claims): void
    {
        $now = time();
        if (isset($claims['exp']) && $claims['exp'] + self::CLOCK_SKEW < $now) {
            throw new RuntimeException('The answer from HBL has expired.');
        }
        if (isset($claims['nbf']) && $claims['nbf'] - self::CLOCK_SKEW > $now) {
            throw new RuntimeException('The answer from HBL is not valid yet.');
        }
        if (filled($this->c['issuer'] ?? null) && isset($claims['iss']) && $claims['iss'] !== $this->c['issuer']) {
            throw new RuntimeException('The answer from HBL names another issuer.');
        }
        $aud = (array) ($claims['aud'] ?? []);
        if (filled($this->c['api_key'] ?? null) && $aud !== [] && ! in_array($this->c['api_key'], $aud, true)) {
            throw new RuntimeException('The answer from HBL is meant for another merchant.');
        }
    }
}
