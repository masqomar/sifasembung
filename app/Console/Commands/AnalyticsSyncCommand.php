<?php

namespace App\Console\Commands;

use App\Models\SocialPost;
use App\Traits\PostManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class AnalyticsSyncCommand extends Command
{
    use PostManager;
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'analytics:sync';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Synchronize analytics data from social media platforms';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        try {
            $this->info('Syncing analytics data...');

            // Get active social media accounts
            $accounts = DB::table('social_accounts')
                ->where('status', '1') // StatusEnum::true = '1'
                ->get();

            $syncedCount = 0;

            foreach ($accounts as $account) {
                // Sync analytics for each account
                $this->syncAccountAnalytics($account);
                $syncedCount++;
                $this->info("Synced analytics for account: {$account->name} (ID: {$account->id})");
            }

            // Update last sync timestamp
            DB::table('settings')
                ->updateOrInsert(
                    ['key' => 'last_analytics_sync'],
                    ['value' => now()->toISOString(), 'updated_at' => now()]
                );

            $message = "Analytics sync completed for {$syncedCount} accounts";
            $this->info($message);
            Log::info($message);

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $error = 'Error syncing analytics: ' . $e->getMessage();
            $this->error($error);
            Log::error($error);
            return Command::FAILURE;
        }
    }

    /**
     * Sync analytics data for a specific account
     */
    private function syncAccountAnalytics($account)
    {
        // Get recent posts for this account
        // $recentPosts = DB::table('social_posts')
        //     ->where('account_id', $account->id)
        //     ->where('posted_at', '>=', now()->subDays(7))
        //     ->where('status', 1) // PostStatus::SUCCESS = 1
        //     ->get();

        SocialPost::where('account_id', $account->id)
            ->where('status', 'published')
            ->whereNotNull('platform_post_id')
            ->where('posted_at', '>=', now()->subDays(7))
            ->with(['account', 'platform'])
            ->chunk(50, function ($posts) {
                foreach ($posts as $post) {
                    $this->updatePostMetrics($post);
                }
            });

        // foreach ($recentPosts as $post) {
        //     // Generate mock analytics data (replace with actual API calls)
        //     $analytics = [
        //         'social_post_id' => $post->id,
        //         'likes' => rand(0, 100),
        //         'comments' => rand(0, 50),
        //         'shares' => rand(0, 25),
        //         'views' => rand(100, 1000),
        //         'engagement_rate' => rand(1, 10) / 100,
        //         'synced_at' => now(),
        //         'created_at' => now(),
        //         'updated_at' => now()
        //     ];

        //     // Update or insert analytics data
        //     DB::table('post_metrics')
        //         ->updateOrInsert(
        //             ['social_post_id' => $post->id],
        //             $analytics
        //         );
        // }
    }
}