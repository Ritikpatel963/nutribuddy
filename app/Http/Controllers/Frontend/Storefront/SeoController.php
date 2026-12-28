<?php

namespace App\Http\Controllers\Frontend\Storefront;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Models\Product;
use App\Support\StorefrontCache;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $hostKey = md5(url('/'));
        $version = StorefrontCache::pdpVersion();
        $blogMarker = Schema::hasTable('blog_posts')
            ? BlogPost::where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now())->count()
                .'.'.(BlogPost::where('status', 'published')->max('updated_at') ?? '0')
            : '0';
        $cacheKey = 'storefront.sitemap.xml.'.$version.'.'.md5($blogMarker).'.'.$hostKey;

        $xml = Cache::remember($cacheKey, now()->addHours(6), function (): string {
            $today = now()->toAtomString();
            $urls = [];

            $staticPages = [
                ['loc' => route('home'), 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '1.0'],
                ['loc' => route('product'), 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '0.9'],
                ['loc' => route('diet_chart'), 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.9'],
                ['loc' => route('ingredients'), 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.8'],
                ['loc' => route('broadcast'), 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.8'],
                ['loc' => route('blog'), 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '0.8'],
                ['loc' => route('testimonials'), 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.7'],
                ['loc' => route('about'), 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.7'],
                ['loc' => route('contact'), 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.6'],
                ['loc' => route('return-policy'), 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.3'],
                ['loc' => route('privacy'), 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.3'],
                ['loc' => route('terms'), 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.3'],
                ['loc' => route('cookies'), 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.3'],
            ];

            foreach ($staticPages as $page) {
                $urls[] = $page;
            }

            if (Schema::hasTable('products')) {
                Product::query()
                    ->where('is_active', true)
                    ->whereNotNull('slug')
                    ->where('slug', '!=', '')
                    ->orderBy('id')
                    ->get(['slug', 'is_featured', 'updated_at'])
                    ->each(function (Product $product) use (&$urls, $today): void {
                        $urls[] = [
                            'loc' => route('product.show', $product->slug),
                            'lastmod' => optional($product->updated_at)->toAtomString() ?? $today,
                            'changefreq' => 'weekly',
                            'priority' => $product->is_featured ? '0.9' : '0.8',
                        ];
                    });
            }

            if (Schema::hasTable('blog_posts')) {
                BlogPost::query()
                    ->where('status', 'published')
                    ->whereNotNull('published_at')
                    ->where('published_at', '<=', now())
                    ->latest('published_at')
                    ->get(['id', 'slug', 'updated_at', 'published_at'])
                    ->each(function (BlogPost $post) use (&$urls, $today): void {
                        $urls[] = [
                            'loc' => route('blog.show', $post->slug ?: $post->id),
                            'lastmod' => optional($post->updated_at ?? $post->published_at)->toAtomString() ?? $today,
                            'changefreq' => 'monthly',
                            'priority' => '0.7',
                        ];
                    });
            }

            return $this->renderXml($urls);
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $sitemapUrl = route('sitemap');

        $lines = [
            'User-agent: GPTBot',
            'Disallow: /',
            '',
            'User-agent: OAI-SearchBot',
            'Disallow: /',
            '',
            'User-agent: ChatGPT-User',
            'Disallow: /',
            '',
            'User-agent: ClaudeBot',
            'Disallow: /',
            '',
            'User-agent: Claude-SearchBot',
            'Disallow: /',
            '',
            'User-agent: Claude-User',
            'Disallow: /',
            '',
            'User-agent: Google-Extended',
            'Disallow: /',
            '',
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /admin/*',
            'Disallow: /user',
            'Disallow: /user/*',
            'Disallow: /checkout',
            'Disallow: /cart',
            'Disallow: /subscribe',
            'Disallow: /login',
            'Disallow: /send-otp',
            'Disallow: /verify-otp',
            'Disallow: /auth/',
            'Disallow: /payment/',
            'Disallow: /diet-chart/payment/',
            'Disallow: /webhooks/',
            'Disallow: /api/',
            'Disallow: /csrf-token',
            'Disallow: /search',
            '',
            'Sitemap: '.$sitemapUrl,
            '',
        ];

        return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** @param list<array{loc: string, lastmod: string, changefreq: string, priority: string}> $urls */
    private function renderXml(array $urls): string
    {
        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($urls as $item) {
            $loc = htmlspecialchars($item['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $lastmod = htmlspecialchars($item['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $changefreq = htmlspecialchars($item['changefreq'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $priority = htmlspecialchars($item['priority'], ENT_XML1 | ENT_QUOTES, 'UTF-8');

            $lines[] = '  <url>';
            $lines[] = "    <loc>{$loc}</loc>";
            $lines[] = "    <lastmod>{$lastmod}</lastmod>";
            $lines[] = "    <changefreq>{$changefreq}</changefreq>";
            $lines[] = "    <priority>{$priority}</priority>";
            $lines[] = '  </url>';
        }

        $lines[] = '</urlset>';

        return implode("\n", $lines)."\n";
    }
}
