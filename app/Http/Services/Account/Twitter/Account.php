<?php

namespace App\Http\Services\Account\Twitter;

use App\Enums\ConnectionType;
use App\Traits\AccountManager;
use App\Enums\AccountType;
use App\Models\Platform;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Arr;
use Coderjerk\BirdElephant\BirdElephant;
use Illuminate\Support\Facades\Http;


use Illuminate\Support\Facades\File;

class Account
{


    use AccountManager;

    public $twUrl, $params;


    const BASE_URL = 'https://twitter.com';
    const API_URL = 'https://api.x.com';

    const UPLOAD_URL = 'https://api.x.com';




    public function __construct()
    {
        $this->twUrl = "https://twitter.com/";

        $this->params = [
            'expansions' => 'pinned_tweet_id',
            'user.fields' => 'id,name,url,verified,username,profile_image_url'
        ];

    }





    /**
     * Summary of authRedirect
     * @param \App\Models\Platform $mediaPlatform
     * @return string
     */
    public static function authRedirect(Platform $mediaPlatform)
    {

        $configuration = $mediaPlatform->configuration;



        $client_id = $configuration->client_id;
        $redirect_uri = url('/account/twitter/callback?medium=' . $mediaPlatform->slug);

        $scope = 'tweet.read tweet.write users.read offline.access media.write';
        $codeChallenge = 'challenge';
        $state = 'state';

        return "https://twitter.com/i/oauth2/authorize?response_type=code&client_id=$client_id&redirect_uri=$redirect_uri&scope=$scope&state=$state&code_challenge=$codeChallenge&code_challenge_method=plain";

    }





    /**
     * Summary of getApiUrl
     * @param string $endpoint
     * @param array $params
     * @param mixed $configuration
     * @param bool $isBaseUrl
     * @return mixed
     */
    public static function getApiUrl(string $endpoint, array $params = [], mixed $configuration, bool $isBaseUrl = false, bool $isUploadUrl = false): string
    {
        $apiUrl = $isUploadUrl ? self::UPLOAD_URL : ($isBaseUrl ? self::BASE_URL : self::API_URL);

        if (str_starts_with($endpoint, '/')) {
            $endpoint = substr($endpoint, 1);
        }

        $v = $configuration->app_version;
        $versionedUrlWithEndpoint = $apiUrl . '/' . ($v ? ($v . '/') : '') . $endpoint;

        if (count($params)) {
            $versionedUrlWithEndpoint .= '?' . http_build_query($params);
        }

        return $versionedUrlWithEndpoint;
    }





    /**
     * Summary of getAccessToken
     * @param string $code
     * @param \App\Models\Platform $mediaPlatform
     * @return \Illuminate\Http\Client\Response
     */
    public static function getAccessToken(string $code, Platform $mediaPlatform)
    {

        $configuration = $mediaPlatform->configuration;

        $client_id = $configuration->client_id;
        $client_secret = $configuration->client_secret;

        $apiUrl = self::getApiUrl('oauth2/token', [
            'code' => $code,
            'grant_type' => 'authorization_code',
            'client_id' => $client_id,
            'redirect_uri' => url('/account/twitter/callback?medium=' . $mediaPlatform->slug),
            'code_verifier' => 'challenge',
        ], $configuration);

        $basicAuthCredential = base64_encode($client_id . ':' . $client_secret);

        return Http::withHeaders([
            'Authorization' => "Basic $basicAuthCredential",
            'Content-Type' => 'application/x-www-form-urlencoded;charset=UTF-8'
        ])->post($apiUrl);


    }



    /**
     * Summary of refreshAccessToken
     * @param \App\Models\Platform $mediaPlatform
     * @param string $token
     * @return \Illuminate\Http\Client\Response
     */
    public static function refreshAccessToken(Platform $mediaPlatform, string $token): \Illuminate\Http\Client\Response
    {

        $configuration = $mediaPlatform->configuration;

        $client_id = $configuration->client_id;
        $client_secret = $configuration->client_secret;
        $basicAuthCredential = base64_encode($client_id . ':' . $client_secret);


        $apiUrl = self::getApiUrl('oauth2/token', [
            'refresh_token' => $token,
            'grant_type' => 'refresh_token',
            'client_id' => $client_id,
        ], $configuration);

        return Http::withHeaders([
            'Authorization' => "Basic $basicAuthCredential",
            'Content-Type' => 'application/x-www-form-urlencoded;charset=UTF-8'
        ])->asForm()->post($apiUrl);
    }





    /**
     * Summary of getAcccount
     * @return \Illuminate\Http\Client\Response
     */
    public function getAcccount(string $token, Platform $mediaPlatform): \Illuminate\Http\Client\Response
    {

        $configuration = $mediaPlatform->configuration;

        $apiUrl = self::getApiUrl('users/me', [
            'user.fields' => 'name,profile_image_url,username',
        ], $configuration);
        return Http::withToken($token)->get($apiUrl);
    }





    /**
     * Summary of saveTwAccount
     * @param mixed $pages
     * @param string $guard
     * @param \App\Models\Platform $mediaPlatform
     * @param string $account_type
     * @param string $is_official
     * @param int|string $dbId
     * @return void
     */
    public static function saveTwAccount(
        mixed $responseData,
        string $guard,
        Platform $mediaPlatform,
        string $account_type,
        string $is_official,
        int|string $dbId = null
    ) {


        $tw = new self();



        $responseData = $responseData->json();

        $expireIn = Arr::get($responseData, 'expires_in');
        $token = Arr::get($responseData, 'access_token');
        $refresh_token = Arr::get($responseData, 'refresh_token');


        $response = $tw->getAcccount($token, $mediaPlatform)->throw();



        $user = $response->json('data');



        $accountInfo = [

            'id' => $user['id'],
            'account_id' => $user['id'],
            'name' => Arr::get($user, 'name', null),
            'avatar' => Arr::get($user, 'profile_image_url'),
            'email' => Arr::get($user, 'email'),
            'token' => $token,

            'access_token_expire_at' => now()->addMonths(2),

            'refresh_token' => $refresh_token,

            'refresh_token_expire_at' => now()->addMonths(2),
        ];


        $response = $tw->saveAccount($guard, $mediaPlatform, $accountInfo, $account_type, $is_official, $dbId);

    }






    /**
     * Summary of getPost
     * @param string $tweetId
     * @param string $token
     * @param \App\Models\Platform $mediaPlatform
     * @return \Illuminate\Http\Client\Response
     */
    public static function getPost(string $tweetId, string $token, Platform $mediaPlatform): \Illuminate\Http\Client\Response
    {

        $configuration = $mediaPlatform->configuration;

        $apiUrl = self::getApiUrl("tweets/{$tweetId}", [
            'tweet.fields' => 'public_metrics,organic_metrics,non_public_metrics'
        ], $configuration);

        return Http::withToken($token)->post($apiUrl);
    }


















    /**
     * Instagram account connecton
     *
     * @param Platform $platform
     * @param array $request
     * @param string $guard
     * @return array
     */
    public function twitter(Platform $platform, array $request, string $guard = 'admin'): array
    {


        $responseStatus = response_status(translate('Authentication failed incorrect keys'), 'error');

        try {

            $accountId = Arr::get($request, 'account_id', null);

            $responseStatus = response_status(translate('Api error'), 'error');
            $consumer_key = Arr::get($request, 'consumer_key', null);
            $consumer_secret = Arr::get($request, 'consumer_secret', null);
            $access_token = Arr::get($request, 'access_token', null);
            $token_secret = Arr::get($request, 'token_secret', null);
            $bearer_token = Arr::get($request, 'bearer_token', null);

            $config = array(
                'consumer_key' => $consumer_key,
                'consumer_secret' => $consumer_secret,
                'bearer_token' => $bearer_token,
                'token_identifier' => $access_token,
                'token_secret' => $token_secret
            );


            $twitter = new BirdElephant($config);

            $response = $twitter->me()->myself([
                'expansions' => 'pinned_tweet_id',
                'user.fields' => 'id,name,url,verified,username,profile_image_url'
            ]);

            if ($response->data && $response->data->id) {
                $responseStatus = response_status(translate('Account Created'));
                $config = array_merge($config, (array) $response->data);

                $config['link'] = $this->twUrl . Arr::get($config, 'username');
                $config['avatar'] = Arr::get($config, 'profile_image_url');

                $config['account_id'] = Arr::get($config, 'id');

                $response = $this->saveAccount($guard, $platform, $config, AccountType::PROFILE->value, ConnectionType::OFFICIAL->value, $accountId);
            }



        } catch (\Exception $ex) {

        }


        return $responseStatus;


    }


    /**
     * Summary of send
     * @param \App\Models\SocialPost $post
     * @return array
     */

    public function send(SocialPost $post): array
    {
        try {
            $account = $post->account;
            $accountToken = $account->token;
            $platform = @$account?->platform;
            $configuration = $platform->configuration;

            $tweetFeed = '';
            if ($post->content)
                $tweetFeed .= $post->content;
            if ($post->link)
                $tweetFeed .= $post->link;

            $mediaIds = [];

            $uploadUrl = self::getApiUrl('media/upload', [], $configuration, false, true);
            $apiUrl = self::getApiUrl('tweets', [], $configuration);

            if ($post->file && $post->file->count() > 0) {
                foreach ($post->file as $key => $file) {
                    $fileURL = imageURL($file, "post", true);

                    // Validate file URL
                    if (!$fileURL || !is_string($fileURL)) {
                        continue;
                    }

                    // Determine if file is remote
                    $isRemote = str_starts_with($fileURL, 'http');

                    // Get MIME type
                    $extension = strtolower(pathinfo($fileURL, PATHINFO_EXTENSION));
                    $mimeMap = [
                        'jpg' => 'image/jpeg',
                        'jpeg' => 'image/jpeg',
                        'png' => 'image/png',
                        'gif' => 'image/gif',
                        'mp4' => 'video/mp4',
                        'mov' => 'video/mp4',
                    ];
                    $mime = $mimeMap[$extension] ?? 'application/octet-stream';

                    // For videos, validate MIME type with File::mimeType
                    $tempPath = null;
                    if (isValidVideoUrl($fileURL)) {
                        if ($isRemote) {
                            // Download to temp file for MIME detection
                            $tempPath = storage_path('app/temp/' . basename($fileURL));
                            $content = @file_get_contents($fileURL);
                            if ($content === false || file_put_contents($tempPath, $content) === false) {
                                continue;
                            }
                            $fileURL = $tempPath; // Use temp path for MIME detection
                        }

                        try {
                            $mime = File::mimeType($fileURL);
                            if (!$mime) {
                                $mime = $mimeMap[$extension] ?? 'video/mp4';
                            }
                        } catch (\Exception $e) {
                            $mime = $mimeMap[$extension] ?? 'video/mp4';
                        }
                    }

                    // Fetch content for upload
                    $content = $isRemote ? @file_get_contents($fileURL) : file_get_contents($fileURL);
                    if ($content === false) {
                        if ($tempPath && file_exists($tempPath))
                            unlink($tempPath);
                        continue;
                    }

                    $size = strlen($content);
                    if ($size === 0) {
                        if ($tempPath && file_exists($tempPath))
                            unlink($tempPath);
                        continue;
                    }

                    $filename = basename($fileURL);

                    if (isValidVideoUrl($fileURL) && $key == 1) {
                        if ($tempPath && file_exists($tempPath))
                            unlink($tempPath);
                        continue;
                    }

                    if (isValidVideoUrl($fileURL)) {
                        // Chunked upload for videos
                        $mediaCategory = 'tweet_video';

                        // INIT
                        $initResponse = Http::withToken($accountToken)
                            ->post($uploadUrl, [
                                'command' => 'INIT',
                                'total_bytes' => $size,
                                'media_type' => $mime,
                                'media_category' => $mediaCategory,
                            ]);

                        if ($initResponse->failed()) {
                            if ($tempPath && file_exists($tempPath))
                                unlink($tempPath);
                            throw new \Exception('Media INIT failed: ' . $initResponse->body());
                        }

                        $mediaId = $initResponse->json()['media_id_string'];

                        // APPEND chunks (4MB)
                        $chunkSize = 4 * 1024 * 1024;
                        $offset = 0;
                        $segment = 0;

                        while ($offset < $size) {
                            $chunk = substr($content, $offset, $chunkSize);
                            $appendResponse = Http::withToken($accountToken)
                                ->attach('media', $chunk, 'chunk')
                                ->post($uploadUrl, [
                                    'command' => 'APPEND',
                                    'media_id' => $mediaId,
                                    'segment_index' => $segment,
                                ]);

                            if ($appendResponse->failed()) {
                                if ($tempPath && file_exists($tempPath))
                                    unlink($tempPath);
                                throw new \Exception('Media APPEND failed: ' . $appendResponse->body());
                            }

                            $offset += $chunkSize;
                            $segment++;
                        }

                        // FINALIZE
                        $finalizeResponse = Http::withToken($accountToken)
                            ->post($uploadUrl, [
                                'command' => 'FINALIZE',
                                'media_id' => $mediaId,
                            ]);

                        if ($finalizeResponse->failed()) {
                            if ($tempPath && file_exists($tempPath))
                                unlink($tempPath);
                            throw new \Exception('Media FINALIZE failed: ' . $finalizeResponse->body());
                        }

                        $finalizeData = $finalizeResponse->json();

                        // Check STATUS for async processing
                        if (isset($finalizeData['processing_info'])) {
                            $checkAfter = $finalizeData['processing_info']['check_after_secs'] ?? 0;
                            sleep($checkAfter);

                            $maxAttempts = 10;
                            $attempt = 0;

                            while (true) {
                                $statusResponse = Http::withToken($accountToken)
                                    ->get($uploadUrl, [
                                        'command' => 'STATUS',
                                        'media_id' => $mediaId,
                                    ]);

                                if ($statusResponse->failed()) {
                                    if ($tempPath && file_exists($tempPath))
                                        unlink($tempPath);
                                    throw new \Exception('Media STATUS failed: ' . $statusResponse->body());
                                }

                                $statusData = $statusResponse->json()['processing_info'];

                                if ($statusData['state'] === 'succeeded') {
                                    break;
                                } elseif ($statusData['state'] === 'failed') {
                                    if ($tempPath && file_exists($tempPath))
                                        unlink($tempPath);
                                    throw new \Exception('Media processing failed: ' . $statusData['error']['message']);
                                }

                                if ($attempt++ >= $maxAttempts) {
                                    if ($tempPath && file_exists($tempPath))
                                        unlink($tempPath);
                                    throw new \Exception('Media processing timeout');
                                }

                                sleep($statusData['check_after_secs'] ?? 5);
                            }
                        }

                        $mediaIds[] = $mediaId;
                    } else {
                        // Simple upload for images/GIFs
                        $mediaCategory = str_contains($mime, 'gif') ? 'tweet_gif' : 'tweet_image';

                        $uploadResponse = Http::withToken($accountToken)
                            ->attach('media', $content, $filename)
                            ->post($uploadUrl, [
                                'media_category' => $mediaCategory,
                                'media_type' => $mime,

                            ]);


                        if ($uploadResponse->failed()) {
                            if ($tempPath && file_exists($tempPath))
                                unlink($tempPath);
                            throw new \Exception('Media upload failed: ' . $uploadResponse->body());
                        }

                        $responseArray = $uploadResponse->json();
                        $mediaData = $responseArray['data'] ?? [];


                        if (isset($mediaData['id'])) {
                            $mediaIds[] = $mediaData['id'];
                        } else {
                            if ($tempPath && file_exists($tempPath))
                                unlink($tempPath);
                            throw new \Exception('Missing media_id in response');
                        }
                    }

                    // Clean up temp file if used
                    if ($tempPath && file_exists($tempPath)) {
                        unlink($tempPath);
                    }
                }
            }

            // Post the tweet
            $postParams = ['text' => $tweetFeed];
            if (count($mediaIds) > 0) {
                $postParams['media'] = ['media_ids' => $mediaIds];
            }

            $response = Http::withToken($accountToken)
                ->post($apiUrl, $postParams);

            $responseJson = $response->json();

            if (isset($responseJson['data']['id'])) {
                return [
                    'status' => true,
                    'response' => translate("Posted Successfully"),
                    'url' => "https://twitter.com/tweet/status/" . $responseJson['data']['id']
                ];
            }

            return [
                'status' => false,
                'response' => $responseJson['detail'] ?? 'Failed to post'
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
     * Get metrics/insights for a Twitter/X post
     *
     * @param SocialPost $post
     * @param SocialAccount $account
     * @return array
     */
    public function getInsight(SocialPost $post, SocialAccount $account): array
    {
        try {
            if (!$account->access_token || !$post->platform_post_id) {
                return [
                    'status' => false,
                    'message' => 'Missing access token or post ID',
                    'metrics' => [],
                ];
            }

            $apiUrl = "https://api.twitter.com/2/tweets/{$post->platform_post_id}?tweet.fields=public_metrics";

            $response = Http::withToken($account->access_token)
                ->get($apiUrl);

            $data = $response->json();
            $metricsData = $data['data']['public_metrics'] ?? [];

            $metrics = [
                'impressions' => $metricsData['impression_count'] ?? 0,
                'engagements' => ($metricsData['like_count'] ?? 0) + ($metricsData['retweet_count'] ?? 0) + ($metricsData['reply_count'] ?? 0) + ($metricsData['quote_count'] ?? 0),
                'likes' => $metricsData['like_count'] ?? 0,
                'shares' => $metricsData['retweet_count'] ?? 0,
                'comments' => $metricsData['reply_count'] ?? 0,
                'reactions' => ($metricsData['like_count'] ?? 0) + ($metricsData['retweet_count'] ?? 0),
                'reach' => 0,
            ];

            return [
                'status' => true,
                'message' => 'Metrics fetched successfully',
                'metrics' => $metrics,
            ];

        } catch (\Throwable $e) {
            return [
                'status' => false,
                'message' => 'Error fetching X metrics: ' . $e->getMessage(),
                'metrics' => [],
            ];
        }
    }

    public function getAudienceInsights(SocialAccount $account): array
    {
        return [
            'status' => false,
            'message' => 'Twitter audience insights are not available via public API.',
            'audience' => [
                'gender_age' => [],
                'country' => [],
                'city' => [],
            ],
        ];
    }

}
