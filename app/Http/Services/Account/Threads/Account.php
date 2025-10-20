<?php

namespace App\Http\Services\Account\Threads;

use App\Traits\AccountManager;
use App\Models\Platform;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

class Account
{
    use AccountManager;

    public $thUrl, $params;

    const BASE_URL = 'https://www.threads.net';
    const API_URL = 'https://graph.threads.net';

    public function __construct()
    {
        $this->thUrl = "https://www.threads.net/";

        $this->params = [
            'fields' => 'id,username,name,profile_picture_url'
        ];
    }

    /**
     * Summary of authRedirect
     * @param \App\Models\Platform $platform
     * @return string
     */
    public static function authRedirect(Platform $platform)
    {
        $configuration = $platform->configuration;

        $client_id = $configuration->client_id;
        $redirect_uri = url('/account/threads/callback?medium=' . $platform->slug);
        $scope = 'threads_basic threads_content_publish threads_manage_replies threads_read_replies threads_manage_insights';
        $state = 'state123';

        return "https://www.threads.net/oauth/authorize?client_id={$client_id}&redirect_uri={$redirect_uri}&scope={$scope}&response_type=code&state={$state}";
    }



    /**
     * Build API URL
     */
    public static function getApiUrl(string $endpoint, array $params = [], mixed $configuration, bool $isBaseUrl = false): string
    {
        $apiUrl = $isBaseUrl ? self::BASE_URL : self::API_URL;

        if (str_starts_with($endpoint, '/')) {
            $endpoint = substr($endpoint, 1);
        }

        $version = $configuration->app_version ?? 'v1.0';

        $url = $apiUrl . '/' . $version . '/' . $endpoint;

        if (count($params)) {
            $url .= '?' . http_build_query($params);
        }

        return $url;
    }

    /**
     * Summary of getAccessToken
     * @param string $code
     * @param \App\Models\Platform $platform
     * @return \Illuminate\Http\Client\Response
     */
    public static function getAccessToken(string $code, Platform $platform)
    {
        $configuration = $platform->configuration;

        return Http::asForm()->post("https://graph.threads.net/oauth/access_token", [
            'client_id' => $configuration->client_id,
            'client_secret' => $configuration->client_secret,
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => url('/account/threads/callback?medium=' . $platform->slug),
        ]);
    }


    public static function getLongLiveToken(string $shortToken, Platform $platform)
    {
        $configuration = $platform->configuration;

        return Http::get("https://graph.threads.net/access_token", [
            'client_secret' => $configuration->client_secret,
            'grant_type' => 'th_exchange_token',
            'access_token' => $shortToken,
        ]);

    }

    /**
     * Refresh token
     */
    public static function refreshAccessToken(Platform $platform, string $token)
    {
        $configuration = $platform->configuration;

        return Http::asForm()->post("https://graph.threads.net/refresh_access_token", [
            'grant_type' => 'th_refresh_token',
            'access_token' => $token,
        ]);
    }

    /**
     * Get logged-in user info
     */
    public function getAcccount(string $token, Platform $platform)
    {
        $configuration = $platform->configuration;

        $apiUrl = self::getApiUrl('me', [
            'fields' => 'id,username,name,profile_picture_url',
            'access_token' => $token
        ], $configuration);

        return Http::get($apiUrl);
    }

    /**
     * Save Threads account
     */
    public static function saveThAccount(
        mixed $responseData,
        string $guard,
        Platform $platform,
        string $account_type,
        string $is_official,
        int|string $dbId = null
    ) {
        $th = new self();
        $responseData = $responseData->json();

        $token = Arr::get($responseData, 'access_token');
        $refresh_token = Arr::get($responseData, 'refresh_token');

        $response = $th->getAcccount($token, $platform)->throw();
        $user = $response->json();

        $accountInfo = [
            'id' => $user['id'],
            'account_id' => $user['id'],
            'name' => Arr::get($user, 'name'),
            'avatar' => Arr::get($user, 'profile_picture_url'),
            'email' => null,
            'token' => $token,
            'access_token_expire_at' => now()->addMonths(2),
            'refresh_token' => $refresh_token,
            'refresh_token_expire_at' => now()->addMonths(2),
        ];

        return $th->saveAccount($guard, $platform, $accountInfo, $account_type, $is_official, $dbId);
    }

    /**
     * Get post details
     */
    public static function getPost(string $postId, string $token, Platform $platform)
    {
        $configuration = $platform->configuration;

        $apiUrl = self::getApiUrl($postId, [
            'fields' => 'id,caption,media_type,media_url,permalink',
            'access_token' => $token
        ], $configuration);

        return Http::get($apiUrl);
    }

    /**
     * Publish post
     */
    public function send(SocialPost $post): array
    {
        try {
            $account = $post->account;
            $accountToken = $account->token;
            $platform = $account->platform;
            $configuration = $platform->configuration;

            $caption = $post->content ?? '';
            if ($post->link) {
                $caption .= ' ' . $post->link;
            }

            $containerUrl = self::getApiUrl("{$account->account_id}/threads", [], $configuration);

            $mediaUrl = null;
            if ($post->file && $post->file->count() > 0) {
                $mediaUrl = imageURL($post->file->first(), "post", true);
            }

            $payload = [
                'access_token' => $accountToken,
                'caption' => $caption,
            ];

            if ($mediaUrl) {
                $payload['image_url'] = $mediaUrl;
            }

            // Step 1: Create container
            $container = Http::post($containerUrl, $payload)->json();

            if (!isset($container['id'])) {
                return [
                    'status' => false,
                    'response' => $container['error']['message'] ?? 'Failed to create container',
                ];
            }

            // Step 2: Publish container
            $publishUrl = self::getApiUrl("{$account->account_id}/threads_publish", [], $configuration);
            $publish = Http::post($publishUrl, [
                'creation_id' => $container['id'],
                'access_token' => $accountToken,
            ])->json();

            if (isset($publish['id'])) {
                return [
                    'status' => true,
                    'response' => translate("Posted Successfully"),
                    'url' => "https://www.threads.net/" . $publish['id'],
                ];
            }

            return [
                'status' => false,
                'response' => $publish['error']['message'] ?? 'Failed to publish',
            ];

        } catch (\Exception $ex) {
            return [
                'status' => false,
                'response' => strip_tags($ex->getMessage()),
                'url' => null
            ];
        }
    }



    /**
     * Get metrics/insights for a Threads post
     *
     * @param SocialPost $post
     * @param SocialAccount $account
     * @return array
     */
    public function getInsight(SocialPost $post, SocialAccount $account): array
    {
        try {
            if (!$account->access_token || !$post->threads_post_id) {
                return [
                    'status' => false,
                    'message' => 'Missing access token or post ID',
                    'metrics' => [],
                ];
            }

            $apiUrl = "https://graph.facebook.com/{$account->platform->app_version}/{$post->platform_post_id}/insights";

            $response = Http::withToken($account->access_token)
                ->get($apiUrl, [
                    'metric' => 'impressions,engagement,likes,comments,shares',
                ]);

            $data = $response->json();
            $insights = $data['data'] ?? [];

            $metrics = [
                'impressions' => $insights[0]['values'][0]['value'] ?? 0,
                'engagements' => $insights[1]['values'][0]['value'] ?? 0,
                'likes' => $insights[2]['values'][0]['value'] ?? 0,
                'comments' => $insights[3]['values'][0]['value'] ?? 0,
                'shares' => $insights[4]['values'][0]['value'] ?? 0,
                'reactions' => $insights[2]['values'][0]['value'] ?? 0,
                'reach' => $insights[0]['values'][0]['value'] ?? 0,
            ];

            return [
                'status' => true,
                'message' => 'Metrics fetched successfully',
                'metrics' => $metrics,
            ];

        } catch (\Throwable $e) {
            return [
                'status' => false,
                'message' => 'Error fetching Threads metrics: ' . $e->getMessage(),
                'metrics' => [],
            ];
        }
    }
}
