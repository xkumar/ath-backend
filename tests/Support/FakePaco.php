<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Jose\Component\Core\AlgorithmManager;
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

/**
 * HBL's side of the conversation, for tests: it has its own copy of the four keys, opens what we send (checking our signature),
 * and answers the way PACO does (signed with its key, encrypted for us). Nothing here talks to the real HBL.
 */
final class FakePaco
{
    /** @var array<string, array{private: string, public: string}> */
    private static array $keys = [];

    public const API_KEY = 'test-api-key-0001';

    /** @var list<array{path: string, claims: array, headers: array}> */
    public array $received = [];

    /** @var array<string, callable|array> what to answer per path: a callable (claims) => response claims */
    public array $answers = [];

    public static function keyPair(string $name): array
    {
        if (! isset(self::$keys[$name])) {
            $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($res, $private);
            self::$keys[$name] = ['private' => $private, 'public' => openssl_pkey_get_details($res)['key']];
        }

        return self::$keys[$name];
    }

    /** Puts the settings of our side (our two private keys, HBL's two public keys) in the config. */
    public static function configure(array $extra = []): void
    {
        config(['payments.gateway' => 'hbl', 'payments.hbl' => array_merge(config('payments.hbl'), [
            'endpoint' => 'https://paco.test', 'office_id' => '9100000001', 'api_key' => self::API_KEY, 'encryption_key_id' => 'kid-123',
            'audience' => 'PacoAudience', 'issuer' => 'PacoIssuer', 'three_ds' => 'Y',
            'merchant_signing_private_key' => self::keyPair('merchant-sign')['private'],
            'merchant_decryption_private_key' => self::keyPair('merchant-decrypt')['private'],
            'paco_encryption_public_key' => self::keyPair('paco-encrypt')['public'],
            'paco_signing_public_key' => self::keyPair('paco-sign')['public'],
        ], $extra)]);
    }

    public function install(): self
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['paco.test/*' => fn (Request $r) => $this->handle($r)]);

        return $this;
    }

    private function handle(Request $r)
    {
        $claims = $this->open($r->body());
        $path = parse_url($r->url(), PHP_URL_PATH);
        $this->received[] = ['path' => $path, 'claims' => $claims, 'headers' => $r->headers()];
        $answer = $this->answers[$path] ?? null;
        if ($answer === null) {
            return Http::response('no answer set', 404);
        }
        $body = is_callable($answer) ? $answer($claims) : $answer;
        if ($body instanceof \Illuminate\Http\Client\Response || $body instanceof \GuzzleHttp\Promise\PromiseInterface) {
            return $body;
        }

        return Http::response($this->seal($body), 200, ['Content-Type' => 'application/jose']);
    }

    /** Opens a request from us: decrypt with HBL's encryption key, check our signature. */
    public function open(string $token): array
    {
        $jwe = (new JweSerializer)->unserialize($token);
        (new JWEDecrypter(new AlgorithmManager([new RSAOAEP, new A128CBCHS256])))->decryptUsingKey($jwe, JWKFactory::createFromKey(self::keyPair('paco-encrypt')['private']), 0);
        $jws = (new JwsSerializer)->unserialize((string) $jwe->getPayload());
        if (! (new JWSVerifier(new AlgorithmManager([new PS256])))->verifyWithKey($jws, JWKFactory::createFromKey(self::keyPair('merchant-sign')['public']), 0)) {
            throw new \RuntimeException('the fake PACO could not verify our signature');
        }
        $this->lastJweHeader = $jwe->getSharedProtectedHeader();

        return json_decode((string) $jws->getPayload(), true, 512, JSON_THROW_ON_ERROR);
    }

    public array $lastJweHeader = [];

    /** An answer from HBL: the claims signed with HBL's key and encrypted for us. */
    public function seal(array $body, array $overrides = [], ?string $signWith = null): string
    {
        $claims = $overrides + $body + ['iss' => 'PacoIssuer', 'aud' => self::API_KEY, 'iat' => time(), 'nbf' => time(), 'exp' => time() + 3600];
        $jws = (new JWSBuilder(new AlgorithmManager([new PS256])))->create()->withPayload(json_encode($claims))
            ->addSignature(JWKFactory::createFromKey(self::keyPair($signWith ?? 'paco-sign')['private']), ['alg' => 'PS256', 'typ' => 'JWT'])->build();
        $jwe = (new JWEBuilder(new AlgorithmManager([new RSAOAEP, new A128CBCHS256])))->create()->withPayload((new JwsSerializer)->serialize($jws, 0))
            ->withSharedProtectedHeader(['alg' => 'RSA-OAEP', 'enc' => 'A128CBC-HS256', 'typ' => 'JWT'])
            ->addRecipient(JWKFactory::createFromKey(self::keyPair('merchant-decrypt')['public']))->build();

        return (new JweSerializer)->serialize($jwe, 0);
    }

    /** The answer to "give me a payment page". */
    public static function pageAnswer(string $url = 'https://pay.paco.test/payment/credit-card?pid=abc', string $internalId = 'ctrl-0001'): array
    {
        return ['response' => ['Data' => ['paymentPage' => ['paymentPageURL' => $url], 'paymentIncompleteResult' => ['controllerInternalID' => $internalId]], 'ApiResponse' => ['ResponseCode' => 'PC-B050000', 'ResponseDescription' => 'Success']]];
    }

    /** The answer to an inquiry about one order, in the shape HBL's test site returns it (records with capitalised names). */
    public static function inquiryAnswer(string $order, ?string $status, ?string $step = null, ?int $cents = 1035, array $more = []): array
    {
        return ['response' => ['Data' => [array_merge([
            'OrderNo' => $order, 'InvoiceNo2C2P' => $status ? 'INV-1' : null, 'ControllerInternalId' => 'ctrl-0001',
            'PaymentStatusInfo' => ['PaymentStatus' => $status, 'PaymentStep' => $step],
            'TransactionAmount' => $cents === null ? null : ['AmountText' => str_pad((string) $cents, 12, '0', STR_PAD_LEFT), 'Amount' => $cents / 100],
            'FailedReason' => null,
        ], $more)], 'ApiResponse' => ['ResponseCode' => 'PC-B050000', 'ResponseDescription' => 'Success']]];
    }
}
