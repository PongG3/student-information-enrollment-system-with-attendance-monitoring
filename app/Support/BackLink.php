<?php

namespace App\Support;

/**
 * Where a page's "Back" link goes: the page the person actually came from (with its filters and search), not a
 * fixed list. It is remembered per page, so it still points there after saving a form on the page, moving between
 * dates of an attendance sheet, or opening an edit form and coming back.
 *
 * Used: the page the link was clicked on (same site, a different page). Ignored, keeping what was remembered:
 * the same page again, a page under this one (its edit form), the sign-in pages, or another site. With nothing
 * remembered (opened from a bookmark or a new tab) the page's usual parent is used.
 */
class BackLink
{
    private const SESSION = 'back_links';

    /** @return array{url: string, label: string} */
    public static function resolve(string $default, string $defaultLabel): array
    {
        $request = request();
        $here = '/' . ltrim($request->path(), '/');
        $remembered = session(self::SESSION, []);

        $from = self::usable((string) $request->headers->get('referer'), $here);
        // Arriving here by pressing Back on that page (its own Back points here) is a return, not a new visit:
        // keep where this page goes back to, so Back never bounces between two pages.
        $fromPath = $from === null ? null : parse_url($from, PHP_URL_PATH);
        if ($fromPath !== null && isset($remembered[$fromPath]) && parse_url($remembered[$fromPath], PHP_URL_PATH) === $here) {
            $from = null;
        }
        if ($from !== null) {
            $remembered[$here] = $from;
            session([self::SESSION => array_slice($remembered, -30, null, true)]);   // keep the list short
        }

        $url = $remembered[$here] ?? null;
        if ($url === null) {
            return ['url' => $default, 'label' => $defaultLabel];
        }

        // Same page as the usual parent (perhaps with filters): keep its clear label, e.g. "Back to student records".
        $samePlace = parse_url($url, PHP_URL_PATH) === parse_url($default, PHP_URL_PATH);

        return ['url' => $url, 'label' => $samePlace ? $defaultLabel : self::labelFor($url)];
    }

    /** "Back to Dashboard", "Back to My Schedule"... when the page is in the menu; otherwise just "Back". */
    private static function labelFor(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        foreach (config('sidebar.' . auth()->user()?->role . '.items', []) as $item) {
            if (isset($item['route']) && \Illuminate\Support\Facades\Route::has($item['route'])
                && parse_url(route($item['route']), PHP_URL_PATH) === $path) {
                return 'Back to ' . $item['label'];
            }
        }

        return 'Back';
    }

    private static function usable(string $referer, string $here): ?string
    {
        if ($referer === '') {
            return null;
        }

        $parts = parse_url($referer);
        $app = parse_url(request()->getSchemeAndHttpHost());
        if (($parts['host'] ?? null) !== ($app['host'] ?? null) || ($parts['port'] ?? null) !== ($app['port'] ?? null)) {
            return null;   // another site
        }

        $path = '/' . ltrim($parts['path'] ?? '/', '/');
        if ($path === $here || str_starts_with($path, rtrim($here, '/') . '/')) {
            return null;   // this page again, or one under it (its edit form)
        }
        if (in_array($path, ['/', '/login', '/forgot-password'], true) || str_starts_with($path, '/account/')) {
            return null;
        }

        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }
}
