<?php

namespace App\Services;

use App\Models\Author;
use App\Models\Post;
use App\Models\Printable;
use App\Models\Story;
use App\Models\VideoSession;
use Illuminate\Support\Facades\URL;

class SitemapService
{
    /**
     * Absolute path of the sitemap storage directory, or of a file inside it.
     */
    public static function path(string $file = ''): string
    {
        $directory = storage_path('app/sitemaps');

        return $file === '' ? $directory : $directory.'/'.$file;
    }

    /**
     * Regenerate all sitemaps and robots.txt.
     * Call this after any model is created, updated, deleted, or status-changed.
     */
    public function generate(): void
    {
        if (! is_dir(self::path())) {
            mkdir(self::path(), 0755, true);
        }

        $this->generateSitemapIndex();
        $this->generateBlogsSitemap();
        $this->generateStoriesSitemap();
        $this->generatePrintablesSitemap();
        $this->generateSessionsSitemap();
        $this->generateRobots();
    }

    /**
     * Build and write storage/app/sitemaps/sitemap.xml as a Sitemap Index.
     */
    private function generateSitemapIndex(): void
    {
        $baseUrl = rtrim(config('app.url'), '/');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        $sitemaps = [
            'blogs-sitemap.xml',
            'stories-sitemap.xml',
            'printables-sitemap.xml',
            'sessions-sitemap.xml',
        ];

        foreach ($sitemaps as $sitemap) {
            $xml .= "    <sitemap>\n";
            $xml .= "        <loc>{$baseUrl}/{$sitemap}</loc>\n";
            $xml .= '        <lastmod>'.now()->toAtomString()."</lastmod>\n";
            $xml .= "    </sitemap>\n";
        }

        $xml .= '</sitemapindex>';

        file_put_contents(self::path('sitemap.xml'), $xml);
    }

    /**
     * Build and write storage/app/sitemaps/blogs-sitemap.xml.
     */
    private function generateBlogsSitemap(): void
    {
        $posts = Post::published()
            ->with('category')
            ->latest('updated_at')
            ->get();

        $baseUrl = rtrim(config('app.url'), '/');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'."\n";
        $xml .= '        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">'."\n";

        // Homepage & Index Page
        $xml .= $this->buildUrlEntry($baseUrl.'/', now()->toAtomString(), 'daily', '1.0');
        $xml .= $this->buildUrlEntry($baseUrl, now()->toAtomString(), 'daily', '0.9');

        // Static Pages
        $xml .= $this->buildUrlEntry($baseUrl.'/about-us', now()->toAtomString(), 'monthly', '0.6');
        $xml .= $this->buildUrlEntry($baseUrl.'/author-sana-kapoor', now()->toAtomString(), 'monthly', '0.6');

        // Author pages, only those with published content (empty pages shouldn't be indexed)
        $authors = Author::query()
            ->where(fn ($query) => $query
                ->whereHas('posts', fn ($posts) => $posts->published())
                ->orWhereHas('stories', fn ($stories) => $stories->published()))
            ->withExists([
                'posts as has_published_posts' => fn ($posts) => $posts->published(),
                'stories as has_published_stories' => fn ($stories) => $stories->published(),
            ])
            ->get();

        foreach ($authors as $author) {
            if ($author->has_published_posts) {
                $xml .= $this->buildUrlEntry($baseUrl.'/author/'.$author->slug(), $author->updated_at->toAtomString(), 'weekly', '0.6');
            }
            if ($author->has_published_stories) {
                $xml .= $this->buildUrlEntry($baseUrl.'/author/'.$author->slug().'/stories', $author->updated_at->toAtomString(), 'weekly', '0.6');
            }
        }

        // Blog Posts
        foreach ($posts as $post) {
            $canonical = $post->canonical_url
                ? rtrim($post->canonical_url, '/')
                : (str_ends_with($baseUrl, '/blogs') ? $baseUrl.'/'.$post->slug : $baseUrl.'/blogs/'.$post->slug);

            // Clean duplicate /blogs/blogs/ pattern if it accidentally exists
            $canonical = str_replace('/blogs/blogs/', '/blogs/', $canonical);

            $xml .= $this->buildUrlEntry(
                $canonical,
                $post->updated_at->toAtomString(),
                'weekly',
                '0.8'
            );
        }

        $xml .= '</urlset>';

        file_put_contents(self::path('blogs-sitemap.xml'), $xml);
    }

    /**
     * Build and write storage/app/sitemaps/stories-sitemap.xml.
     */
    private function generateStoriesSitemap(): void
    {
        $stories = Story::published()
            ->with('storyCategory')
            ->latest('updated_at')
            ->get();

        $baseUrl = rtrim(config('app.url'), '/');
        $baseDomainUrl = str_replace('/blogs', '', $baseUrl);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        // Stories Index Page
        $xml .= $this->buildUrlEntry($baseDomainUrl.'/stories', now()->toAtomString(), 'daily', '0.9');

        // Stories posts
        foreach ($stories as $story) {
            $canonical = $story->canonical_url
                ? rtrim($story->canonical_url, '/')
                : $baseDomainUrl.'/stories/'.$story->slug;

            $xml .= $this->buildUrlEntry(
                $canonical,
                $story->updated_at->toAtomString(),
                'weekly',
                '0.8'
            );
        }

        $xml .= '</urlset>';

        file_put_contents(self::path('stories-sitemap.xml'), $xml);
    }

    /**
     * Build and write storage/app/sitemaps/printables-sitemap.xml.
     * Only the /printables index page is included — individual printable URLs
     * are admin-protected routes and must not be indexed by search engines.
     */
    private function generatePrintablesSitemap(): void
    {
        $baseUrl = rtrim(config('app.url'), '/');
        $baseDomainUrl = str_replace('/blogs', '', $baseUrl);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        // Printables Index Page only — individual /printables/{slug} are admin routes
        $xml .= $this->buildUrlEntry($baseDomainUrl.'/printables', now()->toAtomString(), 'weekly', '0.8');

        $xml .= '</urlset>';

        file_put_contents(self::path('printables-sitemap.xml'), $xml);
    }

    /**
     * Build and write storage/app/sitemaps/sessions-sitemap.xml.
     */
    private function generateSessionsSitemap(): void
    {
        $videoSessions = VideoSession::published()
            ->latest('updated_at')
            ->get();

        $baseUrl = rtrim(config('app.url'), '/');
        $baseDomainUrl = str_replace('/blogs', '', $baseUrl);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        // Parenting Sessions Index Page
        $xml .= $this->buildUrlEntry($baseDomainUrl.'/sessions', now()->toAtomString(), 'weekly', '0.8');

        // Parenting Sessions
        foreach ($videoSessions as $videoSession) {
            $xml .= $this->buildUrlEntry(
                $baseDomainUrl.'/video-sessions/'.$videoSession->slug,
                $videoSession->updated_at->toAtomString(),
                'weekly',
                '0.8'
            );
        }

        $xml .= '</urlset>';

        file_put_contents(self::path('sessions-sitemap.xml'), $xml);
    }

    /**
     * Build a single <url> entry for the sitemap.
     */
    private function buildUrlEntry(string $loc, string $lastmod, string $changefreq, string $priority): string
    {
        return "    <url>\n"
            .'        <loc>'.htmlspecialchars($loc)."</loc>\n"
            ."        <lastmod>{$lastmod}</lastmod>\n"
            ."        <changefreq>{$changefreq}</changefreq>\n"
            ."        <priority>{$priority}</priority>\n"
            ."    </url>\n";
    }

    /**
     * Write public/robots.txt pointing to the sitemap.
     */
    private function generateRobots(): void
    {
        $baseUrl = rtrim(config('app.url'), '/');

        $robots = "User-agent: *\n";
        $robots .= "Allow: /\n";
        $robots .= "\n";
        $robots .= "Sitemap: {$baseUrl}/sitemap.xml\n";

        file_put_contents(public_path('robots.txt'), $robots);
    }
}
