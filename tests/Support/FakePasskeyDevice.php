<?php

namespace Creopse\Creopse\Tests\Support;

use CBOR\ByteStringObject;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\TextStringObject;
use CBOR\UnsignedIntegerObject;
use ParagonIE\ConstantTime\Base64UrlSafe;

/**
 * A phone with one passkey, which signs for real. What it says can be changed
 * to play someone dishonest.
 */
class FakePasskeyDevice
{
    public int $counter = 1;

    public bool $checksThePerson = true;

    public string $origin = 'http://localhost';

    private readonly \OpenSSLAsymmetricKey $key;

    private string $id;

    private string $userHandle = '';

    public function __construct()
    {
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->id = random_bytes(32);
    }

    /** Same identifier, another key */
    public function forged(): self
    {
        $device = new self;
        $device->id = $this->id;
        $device->userHandle = $this->userHandle;
        $device->counter = $this->counter;

        return $device;
    }

    public function create(string $options): string
    {
        $options = json_decode($options, true);
        $this->userHandle = $options['user']['id'];
        $point = openssl_pkey_get_details($this->key)['ec'];
        $coordinate = fn (string $value) => ByteStringObject::create(str_pad($value, 32, "\0", STR_PAD_LEFT));

        $publicKey = MapObject::create()
            ->add(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2))
            ->add(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(-7))
            ->add(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(1))
            ->add(NegativeIntegerObject::create(-2), $coordinate($point['x']))
            ->add(NegativeIntegerObject::create(-3), $coordinate($point['y']));

        $data = $this->authenticatorData($options['rp']['id'], 0x40)
            .str_repeat("\0", 16).pack('n', strlen($this->id)).$this->id.$publicKey;

        $attestation = MapObject::create()
            ->add(TextStringObject::create('fmt'), TextStringObject::create('none'))
            ->add(TextStringObject::create('attStmt'), MapObject::create())
            ->add(TextStringObject::create('authData'), ByteStringObject::create($data));

        return $this->answer([
            'clientDataJSON' => $this->clientData('webauthn.create', $options['challenge']),
            'attestationObject' => Base64UrlSafe::encodeUnpadded((string) $attestation),
        ]);
    }

    public function get(string $options): string
    {
        $options = json_decode($options, true);
        $data = $this->authenticatorData($options['rpId']);
        $client = $this->clientData('webauthn.get', $options['challenge']);
        openssl_sign($data.hash('sha256', Base64UrlSafe::decodeNoPadding($client), true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return $this->answer([
            'clientDataJSON' => $client,
            'authenticatorData' => Base64UrlSafe::encodeUnpadded($data),
            'signature' => Base64UrlSafe::encodeUnpadded($signature),
            'userHandle' => $this->userHandle,
        ]);
    }

    private function authenticatorData(string $domain, int $flags = 0): string
    {
        return hash('sha256', $domain, true)
            .chr($flags | 0x01 | ($this->checksThePerson ? 0x04 : 0))
            .pack('N', $this->counter++);
    }

    private function clientData(string $type, string $challenge): string
    {
        return Base64UrlSafe::encodeUnpadded(json_encode(
            ['type' => $type, 'challenge' => $challenge, 'origin' => $this->origin, 'crossOrigin' => false],
            JSON_UNESCAPED_SLASHES,
        ));
    }

    /**
     * @param  array<string, string>  $response
     */
    private function answer(array $response): string
    {
        $id = Base64UrlSafe::encodeUnpadded($this->id);

        return json_encode(['id' => $id, 'rawId' => $id, 'type' => 'public-key', 'response' => $response, 'clientExtensionResults' => []]);
    }
}
