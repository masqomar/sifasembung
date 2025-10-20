<?php

namespace App\Http\Services\Account\Linkedin;

use App\Models\Platform;
use App\Models\SocialAccount;
use App\Traits\AccountManager;
use App\Models\SocialPost;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Arr;

class Account
{

    use AccountManager;


    const BASE_URL = 'https://linkedin.com';
    const API_URL = 'https://api.linkedin.com';


    public static function getApiUrl(string $endpoint, array $params = [], mixed $configuration, bool $isBaseUrl = false): mixed
    {

        $apiUrl = $isBaseUrl ? self::BASE_URL : self::API_URL;

        if (str_starts_with($endpoint, '/'))
            $endpoint = substr($endpoint, 1);

        $v = @$configuration?->app_version ?? null;

        $versionedUrlWithEndpoint = $apiUrl . '/' . (!$isBaseUrl && $v ? ($v . '/') : '') . $endpoint;

        if (count($params))
            $versionedUrlWithEndpoint .= '?' . http_build_query($params);

        return $versionedUrlWithEndpoint;
    }




    /**
     * Summary of getScopes
     * @return array
     */
    public static function getScopes(string $type = 'auth'): array
    {


        switch ($type) {

            case 'auth':
                return ['openid profile email w_member_social'];

            default:

                return ['openid profile email w_member_social'];
        }

    }







    /**
     * Summary of authRedirect
     * @param \App\Models\Platform $platform
     * @return string
     */
    public static function authRedirect(Platform $platform)
    {


        $scopes = collect(self::getScopes())->join(' ');

        $configuration = $platform->configuration;

        return self::getApiUrl('oauth/v2/authorization', [
            'response_type' => 'code',
            'client_id' => $configuration->client_id,
            'redirect_uri' => url('/account/linkedin/callback?medium=' . $platform->slug),

            'scope' => $scopes,
        ], $configuration, true);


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

        $apiUrl = self::getApiUrl('oauth/v2/accessToken', [
            'code' => $code,
            'grant_type' => 'authorization_code',
            'client_id' => $configuration->client_id,
            'client_secret' => $configuration->client_secret,
            'redirect_uri' => url('/account/linkedin/callback?medium=' . $platform->slug),
        ], $configuration, true);

        return Http::post($apiUrl);
    }




    /**
     * Summary of refreshAccessToken
     * @param \App\Models\Platform $platform
     * @param string $token
     * @return \Illuminate\Http\Client\Response
     */
    public static function refreshAccessToken(Platform $platform, string $token): \Illuminate\Http\Client\Response
    {

        $configuration = $platform->configuration;

        $apiUrl = self::getApiUrl('oauth/v2/accessToken', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $token,
            'client_id' => $configuration->client_id,
            'client_secret' => $configuration->client_secret,
        ], $configuration, true);

        return Http::asForm()->post($apiUrl);
    }





    /**
     * Summary of getAccount
     * @param string $token
     * @param \App\Models\Platform $platform
     * @return \Illuminate\Http\Client\Response
     */
    public static function getAccount(string $token, Platform $platform)
    {
        $apiUrl = self::getApiUrl('v2/userinfo', [], $platform);
        return Http::withToken($token)->get($apiUrl);
    }





    /**
     * Summary of saveLdAccount
     * @param mixed $user
     * @param string $guard
     * @param \App\Models\Platform $platform
     * @param string $account_type
     * @param string $is_official
     * @param int|string $dbId
     * @return void
     */
    public static function saveLdAccount(
        mixed $user,
        string $guard,
        Platform $platform,
        string $account_type,
        string $is_official,
        string $token,
        mixed $tokenExpireIn,
        int|string $dbId = null
    ) {


        $ld = new self();

        $accountInfo = [

            'id' => $user['sub'],
            'account_id' => $user['sub'],
            'name' => Arr::get($user, 'name', null),
            'avatar' => Arr::get($user, 'picture'),
            'email' => Arr::get($user, 'email'),
            'token' => $token,

            'access_token_expire_at' => now()->seconds($tokenExpireIn),
            'refresh_token' => $token,
            'refresh_token_expire_at' => now()->seconds($tokenExpireIn),
        ];


        $response = $ld->saveAccount($guard, $platform, $accountInfo, $account_type, $is_official, $dbId);

    }






    public function send(SocialPost $post): array
    {

        $status = true;
        try {
            $account = $post->account;
            $token = $account->token;


            $linkedin_id = $account->account_id;

            $platform = @$account?->platform;

            $configuration = $platform->configuration;



            if ($post->file && $post->file->count() > 0) {

                $uploadedMedia = collect([]);

                foreach ($post->file as $file) {

                    $fileURL = imageURL($file, "post", true);

                    $imageContainer = $this->apiClient($token)
                        ->post(self::getApiUrl('rest/images', [
                            'action' => 'initializeUpload'
                        ], $configuration), [
                            "initializeUploadRequest" => ["owner" => "urn:li:person:{$linkedin_id}"]
                        ])
                        ->json('value');


                    $response = $this->apiClient($token)
                        ->attach('file', fopen($fileURL, 'r'))
                        ->post($imageContainer['uploadUrl']);

                    if ($response->created()) {
                        $uploadedMedia->push($imageContainer);
                    }

                }


                $postImages = $uploadedMedia->map(function ($item) {
                    return ['id' => $item['image']];
                });

                $attachMediaObj = ($postImages->count() > 1) ? [
                    "content" => [
                        "multiImage" => [
                            "images" => $postImages->toArray()
                        ]
                    ]
                ] : [
                    "content" => [
                        "media" => [
                            "id" => $postImages->value('id')
                        ]
                    ]
                ];


                $post = [
                    "author" => "urn:li:person:{$linkedin_id}",
                    "commentary" => $post->content ?? '',
                    "visibility" => 'PUBLIC',
                    "distribution" => [
                        "feedDistribution" => 'MAIN_FEED',
                        "targetEntities" => [],
                        "thirdPartyDistributionChannels" => []
                    ],
                    "lifecycleState" => "PUBLISHED",
                    "isReshareDisabledByAuthor" => false,
                    ...$attachMediaObj
                ];

                $response = $this->apiClient($token)->post(self::getApiUrl('rest/posts', [], $configuration), $post);


                if ($response->successful()) {

                    return [
                        'status' => true,
                        'response' => translate("Posted Successfully"),
                        'url' => null
                    ];


                }

                return [
                    'status' => false,
                    'response' => @$response->json('message') ?? translate("Failed to post"),
                    'url' => null
                ];


            } else {

                $post = [
                    "author" => "urn:li:person:{$linkedin_id}",
                    "commentary" => $post->content ?? '',
                    "visibility" => 'PUBLIC',
                    "distribution" => [
                        "feedDistribution" => 'MAIN_FEED',
                        "targetEntities" => [],
                        "thirdPartyDistributionChannels" => []
                    ],
                    "lifecycleState" => "PUBLISHED",
                    "isReshareDisabledByAuthor" => false
                ];


                $response = $this->apiClient($token)->post(self::getApiUrl('rest/posts', [], $configuration), $post);




                if ($response->successful()) {

                    return [
                        'status' => true,
                        'response' => translate("Posted Successfully"),
                        'url' => null
                    ];

                }

                return [
                    'status' => false,
                    'response' => @$response->json('message') ?? translate("Failed to post"),
                    'url' => null
                ];

            }


        } catch (\Exception $ex) {
            $status = false;
            $message = strip_tags($ex->getMessage());
        }

        return [
            'status' => $status,
            'response' => $message,
            'url' => null
        ];

    }


    private function uploadImage(string $imagePath, string $token, int|string $clinetId)
    {
        $url = 'https://api.linkedin.com/v2/assets?action=registerUpload';
        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        $response = Http::post($url, [
            'registerUploadRequest' => [
                'recipes' => ['urn:li:digitalmediaRecipe:feedshare-image'],
                'owner' => 'urn:li:person:' . $clinetId,
            ],
        ], $headers);

        $uploadUrl = $response['value']['uploadMechanism']['com.linkedin.digitalmedia.uploading.MediaUploadHttpRequest']['uploadUrl'];

        $imageResponse = Http::put($uploadUrl, [
            'Content-Type' => 'application/octet-stream',
            'Authorization' => 'Bearer ' . $token,
        ], file_get_contents($imagePath));

        return $imageResponse;
    }






    private function apiClient($token)
    {
        return Http::withHeaders([
            'X-Restli-Protocol-Version' => '2.0.0',
            'LinkedIn-Version' => '202509',
        ])->withToken($token)->retry(1, 3000);
    }

    /**
     * Get metrics/insights for a LinkedIn post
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

            $apiUrl = "https://api.linkedin.com/v2/ugcPosts/{$post->platform_post_id}?projection=(id,specificContent(com.linkedin.ugc.ShareContent),lifecycleState,created,time,insights)";

            $response = Http::withToken($account->access_token)
                ->get($apiUrl);

            $data = $response->json();

            // Map LinkedIn insights to your metrics table format
            $metrics = [
                'impressions' => $data['insights']['impressionCount'] ?? 0,
                'engagements' => $data['insights']['engagementsCount'] ?? 0,
                'reactions' => $data['insights']['reactionsCount'] ?? 0,
                'comments' => $data['insights']['commentCount'] ?? 0,
                'shares' => $data['insights']['shareCount'] ?? 0,
                'likes' => $data['insights']['likeCount'] ?? 0,
                'reach' => $data['insights']['impressionCount'] ?? 0,
            ];

            return [
                'status' => true,
                'message' => 'Metrics fetched successfully',
                'metrics' => $metrics,
            ];

        } catch (\Throwable $e) {
            return [
                'status' => false,
                'message' => 'Error fetching LinkedIn metrics: ' . $e->getMessage(),
                'metrics' => [],
            ];
        }
    }



    public function getAudienceInsights(SocialAccount $account): array
    {
        try {
            $url = "https://api.linkedin.com/v2/organizationPageStatistics?q=organization&organization={$account->account_id}";
            $response = Http::withToken($account->access_token)->get($url);
            $data = $response->json();

            if (!isset($data['elements'][0])) {
                throw new \Exception($data['message'] ?? 'Invalid API response');
            }

            $element = $data['elements'][0];

            // Normalize LinkedIn’s data into same structure
            $audience = [
                'gender_age' => [], // LinkedIn does not expose gender/age
                'country' => $element['followerCountsByCountry'] ?? [],
                'city' => [], // Not directly provided
            ];

            return [
                'status' => true,
                'message' => 'LinkedIn audience insights fetched successfully',
                'audience' => $audience,
            ];
        } catch (\Throwable $e) {
            return [
                'status' => false,
                'message' => 'Error fetching LinkedIn audience insights: ' . $e->getMessage(),
                'audience' => [
                    'gender_age' => [],
                    'country' => [],
                    'city' => [],
                ],
            ];
        }
    }



}
