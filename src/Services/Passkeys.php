<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Models\UserPasskey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Signing in with the fingerprint, the face or the code of a device (WebAuthn).
 *
 * The device must check the person each time: a passkey is then both something
 * they have and something they are, and no code is asked for.
 *
 * What the browser receives and sends goes as JSON in a text, because the
 * requests and the answers of the API have the case of their keys changed.
 */
class Passkeys
{
    public const VALID_SECONDS = 300;

    public const MAX_PER_USER = 20;

    /** ES256, then RS256 for the older Windows */
    private const ALGORITHMS = [-7, -257];

    private ?SerializerInterface $serializer = null;

    private ?AttestationStatementSupportManager $attestations = null;

    /**
     * @return array{token: string, options: string}
     */
    public function startAdding(User $user, Request $request): array
    {
        $options = PublicKeyCredentialCreationOptions::create(
            rp: PublicKeyCredentialRpEntity::create(
                (string) (AppInformation::where('key', 'name')->value('value') ?: config('app.name')),
                $this->domain($request),
            ),
            user: PublicKeyCredentialUserEntity::create(
                (string) ($user->email ?: $user->username),
                // The device keeps it: it must not say which account it is
                hash_hmac('sha256', "passkey|{$user->id}", (string) config('app.key'), true),
                trim("{$user->firstname} {$user->lastname}") ?: (string) $user->username,
            ),
            challenge: random_bytes(32),
            pubKeyCredParams: array_map(fn (int $algorithm) => PublicKeyCredentialParameters::createPk($algorithm), self::ALGORITHMS),
            authenticatorSelection: AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                // Kept with the account it is for: no username to type
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
            ),
            attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            excludeCredentials: UserPasskey::where('user_id', $user->id)->get()
                ->map(fn (UserPasskey $passkey) => PublicKeyCredentialDescriptor::create(
                    PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                    $this->recordOf($passkey)->publicKeyCredentialId,
                ))->all(),
            timeout: self::VALID_SECONDS * 1000,
        );

        return $this->remember("add|{$user->id}", $options);
    }

    public function add(User $user, Request $request, string $token, string $credential, string $name): UserPasskey|ResponseErrorCode
    {
        $options = $this->recall("add|{$user->id}", $token, PublicKeyCredentialCreationOptions::class);

        if (! $options) {
            return ResponseErrorCode::AUTH_PASSKEY_EXPIRED;
        }

        try {
            $response = $this->read($credential)->response;

            if (! $response instanceof AuthenticatorAttestationResponse) {
                return ResponseErrorCode::AUTH_PASSKEY_REFUSED;
            }

            $record = AuthenticatorAttestationResponseValidator::create($this->steps($request)->creationCeremony())
                ->check($response, $options, $this->domain($request));

            // The same one twice is refused by the unique index
            return UserPasskey::create([
                'user_id' => $user->id,
                'name' => $name,
                'credential_hash' => hash('sha256', $record->publicKeyCredentialId),
                'credential' => json_decode($this->json($record), true, flags: JSON_THROW_ON_ERROR),
            ]);
        } catch (Throwable $problem) {
            return $this->refuse($problem);
        }
    }

    /**
     * The device says which account it has a passkey for: nothing is asked
     * before, so nothing is told about the accounts.
     *
     * @return array{token: string, options: string}
     */
    public function startLogin(Request $request): array
    {
        return $this->remember('login', PublicKeyCredentialRequestOptions::create(
            challenge: random_bytes(32),
            rpId: $this->domain($request),
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            timeout: self::VALID_SECONDS * 1000,
        ));
    }

    /**
     * The passkey that answered, whose owner is then known.
     */
    public function login(Request $request, string $token, string $credential): UserPasskey|ResponseErrorCode
    {
        $options = $this->recall('login', $token, PublicKeyCredentialRequestOptions::class);

        if (! $options) {
            return ResponseErrorCode::AUTH_PASSKEY_EXPIRED;
        }

        try {
            $sent = $this->read($credential);
            $response = $sent->response;

            if (! $response instanceof AuthenticatorAssertionResponse) {
                return ResponseErrorCode::AUTH_PASSKEY_REFUSED;
            }

            // Locked: the counter tells a copied key from the real one
            return DB::transaction(function () use ($request, $options, $sent, $response) {
                $passkey = UserPasskey::where('credential_hash', hash('sha256', $sent->rawId))->lockForUpdate()->first();

                if (! $passkey) {
                    return ResponseErrorCode::AUTH_PASSKEY_UNKNOWN;
                }

                $record = $this->recordOf($passkey);
                $record = AuthenticatorAssertionResponseValidator::create($this->steps($request)->requestCeremony())
                    ->check($record, $response, $options, $this->domain($request), $record->userHandle);

                $passkey->update([
                    'credential' => json_decode($this->json($record), true, flags: JSON_THROW_ON_ERROR),
                    'last_used_at' => now(),
                ]);

                return $passkey;
            });
        } catch (Throwable $problem) {
            return $this->refuse($problem);
        }
    }

    /**
     * A passkey only works on the domain it was made for, and the browser
     * makes sure of it.
     */
    private function domain(Request $request): string
    {
        return (string) (config('creopse.passkeys.domain') ?: $request->getHost());
    }

    private function steps(Request $request): CeremonyStepManagerFactory
    {
        $steps = new CeremonyStepManagerFactory;
        // Behind a proxy, the request may look like plain HTTP. A browser
        // only has passkeys on HTTPS pages, and on the computer itself.
        $steps->setAllowedOrigins(array_values(array_unique([
            $request->getSchemeAndHttpHost(),
            'https://'.$request->getHttpHost(),
            'https://'.$request->getHost(),
        ])));
        $steps->setAttestationStatementSupportManager($this->attestations());

        return $steps;
    }

    private function refuse(Throwable $problem): ResponseErrorCode
    {
        Log::info('Passkey refused: '.$problem->getMessage());

        return ResponseErrorCode::AUTH_PASSKEY_REFUSED;
    }

    private function read(string $credential): PublicKeyCredential
    {
        return $this->serializer()->deserialize($credential, PublicKeyCredential::class, 'json');
    }

    private function recordOf(UserPasskey $passkey): CredentialRecord
    {
        return $this->serializer()->deserialize(json_encode($passkey->credential, JSON_THROW_ON_ERROR), CredentialRecord::class, 'json');
    }

    private function json(object $value): string
    {
        return $this->serializer()->serialize($value, 'json', [AbstractObjectNormalizer::SKIP_NULL_VALUES => true]);
    }

    /**
     * @return array{token: string, options: string}
     */
    private function remember(string $purpose, object $options): array
    {
        $token = Base64UrlSafe::encodeUnpadded(random_bytes(32));
        $json = $this->json($options);
        Cache::put($this->cacheKey($purpose, $token), $json, self::VALID_SECONDS);

        return ['token' => $token, 'options' => $json];
    }

    /**
     * What was asked, which is answered once.
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    private function recall(string $purpose, string $token, string $class): ?object
    {
        $json = Cache::pull($this->cacheKey($purpose, $token));

        return is_string($json) ? $this->serializer()->deserialize($json, $class, 'json') : null;
    }

    private function cacheKey(string $purpose, string $token): string
    {
        return 'creopse-passkey:'.hash('sha256', Str::finish($purpose, '|').$token);
    }

    private function serializer(): SerializerInterface
    {
        return $this->serializer ??= (new WebauthnSerializerFactory($this->attestations()))->create();
    }

    /**
     * Any device is welcome: none has to prove its make.
     */
    private function attestations(): AttestationStatementSupportManager
    {
        return $this->attestations ??= new AttestationStatementSupportManager([new NoneAttestationStatementSupport]);
    }
}
