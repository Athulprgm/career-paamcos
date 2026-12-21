<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentDeviceToken;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FcmService
{
    private const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const OAUTH_TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function __construct(
        protected ?NotificationRecipientFilter $recipientFilter = null
    ) {}

    protected function recipientFilter(): NotificationRecipientFilter
    {
        return $this->recipientFilter ??= app(NotificationRecipientFilter::class);
    }

    /**
     * Determine whether FCM HTTP v1 credentials are available and enabled.
     */
    public function isConfigured(): bool
    {
        if (! (bool) config('services.firebase.enabled', true)) {
            return false;
        }

        $credentials = $this->loadServiceAccount();

        return $credentials !== null
            && ! empty($credentials['client_email'])
            && ! empty($credentials['private_key'])
            && ! empty($this->resolveProjectId($credentials));
    }

    /**
     * Resolve the expected local file path for FIREBASE_CREDENTIALS (if path-based).
     */
    public function getExpectedCredentialsPath(): string
    {
        $configured = trim((string) config('services.firebase.credentials', ''));
        if ($configured === '' || str_starts_with($configured, '{')) {
            return storage_path('app/firebase/service-account.json');
        }

        if (str_starts_with($configured, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $configured)) {
            return $configured;
        }

        return base_path($configured);
    }

    /**
     * Send a push notification to all active devices registered for an agent.
     *
     * @param  array<string, scalar|null>  $data
     */
    public function sendToAgent(
        Agent $agent,
        string $title,
        string $body,
        array $data = [],
        User|int|null $performedBy = null,
        bool $allowSelfNotification = false
    ): int {
        $result = $this->sendDiagnosticPush(
            agent: $agent,
            title: $title,
            body: $body,
            data: $data,
            performedBy: $performedBy,
            allowSelfNotification: $allowSelfNotification
        );

        return $result['sent_count'];
    }

    /**
     * Send a push notification and return detailed delivery diagnostics.
     *
     * @param  array<string, scalar|null>  $data
     * @return array{
     *     configured: bool,
     *     token_count: int,
     *     sent_count: int,
     *     errors: array<int, string>,
     *     skipped_self?: bool
     * }
     */
    public function sendDiagnosticPush(
        Agent $agent,
        string $title,
        string $body,
        array $data = [],
        User|int|null $performedBy = null,
        bool $allowSelfNotification = false
    ): array {
        $filter = $this->recipientFilter();
        $actorUserId = $filter->resolveActorUserId($performedBy);
        $type = (string) ($data['type'] ?? '');
        $allowSelf = $allowSelfNotification || $filter->isExceptionType($type);

        if (! $filter->shouldNotifyAgent($agent, $actorUserId, $type, $allowSelf)) {
            return [
                'configured' => $this->isConfigured(),
                'token_count' => 0,
                'sent_count' => 0,
                'errors' => [],
                'skipped_self' => true,
            ];
        }

        $rawTokens = AgentDeviceToken::query()
            ->where('agent_id', $agent->id)
            ->where('is_active', true)
            ->with('agent:id,user_id')
            ->get();

        $tokens = $filter->filterDeviceTokens($rawTokens, $actorUserId, $allowSelf);

        if (! $this->isConfigured()) {
            return [
                'configured' => false,
                'token_count' => $tokens->count(),
                'sent_count' => 0,
                'errors' => ['Firebase service account credentials are not configured (FIREBASE_CREDENTIALS).'],
            ];
        }

        if ($tokens->isEmpty()) {
            return [
                'configured' => true,
                'token_count' => 0,
                'sent_count' => 0,
                'errors' => ['No active FCM device tokens registered for this agent.'],
            ];
        }

        $credentials = $this->loadServiceAccount();
        if ($credentials === null) {
            return [
                'configured' => false,
                'token_count' => $tokens->count(),
                'sent_count' => 0,
                'errors' => ['Could not read Firebase service account JSON.'],
            ];
        }

        $projectId = $this->resolveProjectId($credentials);
        $accessToken = $this->getAccessToken($credentials);
        if (! $projectId || ! $accessToken) {
            return [
                'configured' => true,
                'token_count' => $tokens->count(),
                'sent_count' => 0,
                'errors' => ['Failed to obtain Google OAuth2 access token for FCM.'],
            ];
        }

        $stringData = $this->stringifyDataPayload($data);
        $channelId = (string) config('services.firebase.channel_id', 'high_importance_channel');
        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $sentCount = 0;
        $errors = [];

        foreach ($tokens as $deviceToken) {
            $payload = [
                'message' => [
                    'token' => $deviceToken->token,
                    'notification' => [
                        'title' => $title,
                        'body' => $body,
                    ],
                    'data' => $stringData,
                    'android' => [
                        'priority' => 'HIGH',
                        'notification' => [
                            'channel_id' => $channelId,
                            'sound' => 'default',
                            'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                        ],
                    ],
                    'apns' => [
                        'headers' => [
                            'apns-priority' => '10',
                        ],
                        'payload' => [
                            'aps' => [
                                'sound' => 'default',
                            ],
                        ],
                    ],
                ],
            ];

            try {
                $response = Http::withToken($accessToken)
                    ->acceptJson()
                    ->timeout(10)
                    ->post($endpoint, $payload);

                if ($response->successful()) {
                    $deviceToken->updateQuietly(['last_used_at' => now()]);
                    $sentCount++;

                    continue;
                }

                $errorBody = $response->json();
                $errorCode = (string) data_get($errorBody, 'error.details.0.errorCode', data_get($errorBody, 'error.status', 'HTTP_'.$response->status()));
                $errorMessage = (string) data_get($errorBody, 'error.message', $response->body());

                if ($response->status() === 404 || in_array($errorCode, ['UNREGISTERED', 'NOT_FOUND', 'INVALID_ARGUMENT'], true)) {
                    $deviceToken->updateQuietly(['is_active' => false]);
                }

                $errors[] = "{$errorCode}: {$errorMessage}";

                Log::warning('FCM push delivery failed', [
                    'agent_id' => $agent->id,
                    'status' => $response->status(),
                    'error_code' => $errorCode,
                    'response' => $response->body(),
                ]);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
                Log::warning('FCM push exception', [
                    'agent_id' => $agent->id,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return [
            'configured' => true,
            'token_count' => $tokens->count(),
            'sent_count' => $sentCount,
            'errors' => $errors,
        ];
    }

    /**
     * Load and decode the Firebase Service Account JSON credentials.
     *
     * @return array<string, mixed>|null
     */
    protected function loadServiceAccount(): ?array
    {
        $configured = config('services.firebase.credentials');
        if (empty($configured) || ! is_string($configured)) {
            return null;
        }

        $trimmed = trim($configured);
        $rawJson = null;

        if (str_starts_with($trimmed, '{')) {
            $rawJson = $trimmed;
        } else {
            $candidatePaths = [$trimmed];
            if (! str_starts_with($trimmed, '/') && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $trimmed)) {
                $candidatePaths[] = base_path($trimmed);
                $candidatePaths[] = storage_path($trimmed);
            }

            foreach ($candidatePaths as $path) {
                if (is_file($path) && is_readable($path)) {
                    $rawJson = file_get_contents($path) ?: null;
                    break;
                }
            }
        }

        if ($rawJson === null) {
            return null;
        }

        $decoded = json_decode($rawJson, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Resolve the Firebase project ID from credentials or config.
     *
     * @param  array<string, mixed>  $credentials
     */
    protected function resolveProjectId(array $credentials): ?string
    {
        $projectId = $credentials['project_id'] ?? config('services.firebase.project_id');

        return is_string($projectId) && trim($projectId) !== '' ? trim($projectId) : null;
    }

    /**
     * Obtain and cache a Google OAuth2 access token for FCM HTTP v1.
     *
     * @param  array<string, mixed>  $credentials
     */
    protected function getAccessToken(array $credentials): ?string
    {
        $clientEmail = (string) ($credentials['client_email'] ?? '');
        $privateKey = (string) ($credentials['private_key'] ?? '');
        if ($clientEmail === '' || $privateKey === '') {
            return null;
        }

        $cacheKey = 'fcm_oauth_access_token_'.md5($clientEmail);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $now = time();
        $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64UrlEncode((string) json_encode([
            'iss' => $clientEmail,
            'scope' => self::FCM_SCOPE,
            'aud' => self::OAUTH_TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $signingInput = "{$header}.{$claims}";
        $signature = '';
        $signed = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        if (! $signed) {
            Log::warning('FCM OAuth JWT signing failed.');

            return null;
        }

        $jwt = $signingInput.'.'.$this->base64UrlEncode($signature);

        $response = Http::asForm()
            ->timeout(10)
            ->post(self::OAUTH_TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

        if (! $response->successful()) {
            Log::warning('FCM OAuth token exchange failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return null;
        }

        $token = $response->json('access_token');
        if (is_string($token) && $token !== '') {
            Cache::put($cacheKey, $token, 3000);

            return $token;
        }

        return null;
    }

    /**
     * Convert data payload values to strings as required by FCM HTTP v1.
     *
     * @param  array<string, scalar|null>  $data
     * @return array<string, string>
     */
    protected function stringifyDataPayload(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if ($value !== null) {
                $result[(string) $key] = (string) $value;
            }
        }

        return $result;
    }

    protected function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
