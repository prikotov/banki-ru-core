<?php
/**
 * Общий клиент banki-ru-core: HTTP, разбор JSON-LD отзывов банка и страницы акции,
 * CLI-помощники. PHP 8.4+, ext-curl, ext-mbstring. Без composer.
 *
 * Banki.ru отдаёт отзывы и рейтинг в JSON-LD (schema.org) прямо в HTML. Форум
 * («Рынок ценных бумаг», FID=5) — JS-приложение: в HTML нет данных, только через
 * headless Chrome (web-research-fallback); в навык не входит.
 */
declare(strict_types=1);

final class BankiRuClient
{
    public const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
    public const HOST = 'https://www.banki.ru';
    public const PAUSE_US = 500000;

    public static function baseUrl(): string
    {
        $v = getenv('BANKI_RU_CORE_BASE_URL');
        return rtrim(is_string($v) && $v !== '' ? $v : self::HOST, '/');
    }

    public static function timeout(): int
    {
        $v = getenv('BANKI_RU_CORE_TIMEOUT');
        return is_string($v) && preg_match('~^\d+$~', $v) === 1 ? (int)$v : 40;
    }

    public static function nowUtc(): string
    {
        return gmdate('Y-m-d H:i:s') . ' UTC';
    }

    public static function http(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::timeout(),
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml', 'Accept-Language: ru-RU,ru;q=0.9'],
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        unset($ch);
        usleep(self::PAUSE_US);
        return ['body' => is_string($body) ? $body : $err, 'status' => $status];
    }

    public static function get(string $url): string
    {
        $r = self::http($url);
        if ($r['status'] !== 200) {
            self::fail("HTTP {$r['status']} — {$url}", ['url' => $url, 'hint' => 'web-research-fallback']);
        }
        return $r['body'];
    }

    // ------------------------------------------------------------------
    // Разбор (чистые функции)
    // ------------------------------------------------------------------

    /** Все JSON-LD блоки страницы → массивы. */
    public static function jsonLd(string $html): array
    {
        $out = [];
        if (preg_match_all('~<script type="application/ld\+json">\s*(\{.*?\})\s*</script>~us', $html, $mm) !== false) {
            foreach ($mm[1] as $raw) {
                $d = json_decode($raw, true);
                if (is_array($d)) {
                    $out[] = $d;
                }
            }
        }
        return $out;
    }

    public static function text(string $s): string
    {
        $s = html_entity_decode(preg_replace('~<[^>]+>~u', '', $s) ?? $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('~\s+~u', ' ', $s) ?? $s);
    }

    /**
     * Страница отзывов банка → aggregate (ratingValue, reviewCount, bestRating) и
     * review[]: author, date, datePublished, text, rating (если есть).
     */
    public static function parseReviews(string $html, int $maxText = 600): array
    {
        $agg = null;
        $reviews = [];
        foreach (self::jsonLd($html) as $d) {
            if (isset($d['@type'], $d['aggregateRating']) && in_array($d['@type'], ['Organization', 'BankOrCreditUnion', 'LocalBusiness', 'FinancialService'], true)) {
                $agg = [
                    'name' => $d['name'] ?? null,
                    'rating_value' => isset($d['aggregateRating']['ratingValue']) ? (float)$d['aggregateRating']['ratingValue'] : null,
                    'review_count' => isset($d['aggregateRating']['reviewCount']) ? (int)$d['aggregateRating']['reviewCount'] : null,
                    'best_rating' => isset($d['aggregateRating']['bestRating']) ? (float)$d['aggregateRating']['bestRating'] : null,
                ];
                foreach (is_array($d['review'] ?? null) ? $d['review'] : [] as $r) {
                    $text = self::text((string)($r['description'] ?? $r['reviewBody'] ?? ''));
                    if ($maxText > 0 && mb_strlen($text, 'UTF-8') > $maxText) {
                        $text = mb_substr($text, 0, $maxText, 'UTF-8') . '…';
                    }
                    $date = (string)($r['datePublished'] ?? '');
                    $reviews[] = [
                        'author' => $r['author']['name'] ?? ($r['author'] ?? null),
                        'date' => substr($date, 0, 10) !== '' ? substr($date, 0, 10) : null,
                        'date_published' => $date !== '' ? $date : null,
                        'rating' => isset($r['reviewRating']['ratingValue']) ? (float)$r['reviewRating']['ratingValue'] : null,
                        'title' => isset($r['name']) ? self::text((string)$r['name']) : null,
                        'text' => $text,
                        'url' => $r['url'] ?? null,
                    ];
                }
                break;
            }
        }
        if ($agg === null) {
            return ['aggregate' => null, 'reviews' => []];
        }
        usort($reviews, static fn(array $a, array $b): int => strcmp((string)$b['date_published'], (string)$a['date_published']));
        return ['aggregate' => $agg, 'reviews' => $reviews];
    }

    /**
     * Страница акции /investment/share/{slug}_{TICKER}/ → цена, изменение, народный
     * рейтинг (из JSON-LD Product.aggregateRating, шкала 10), уровень риска и
     * консенсус аналитиков (из текста блока параметров).
     */
    public static function parseShare(string $html, string $ticker): array
    {
        $title = preg_match('~<title>(.*?)</title>~us', $html, $m) === 1 ? self::text($m[1]) : null;
        $price = null;
        if ($title !== null && preg_match('~цена\s+[A-Z0-9]+\s+сегодня\s+([\d\s.,]+)\s*руб~u', $title, $p) === 1) {
            $price = (float)str_replace([',', ' '], ['.', ''], $p[1]);
        }
        $agg = null;
        foreach (self::jsonLd($html) as $d) {
            if (($d['@type'] ?? '') === 'Product' && isset($d['aggregateRating'])) {
                $agg = [
                    'rating_value' => isset($d['aggregateRating']['ratingValue']) ? (float)$d['aggregateRating']['ratingValue'] : null,
                    'review_count' => isset($d['aggregateRating']['reviewCount']) ? (int)$d['aggregateRating']['reviewCount'] : null,
                    'best_rating' => isset($d['aggregateRating']['bestRating']) ? (float)$d['aggregateRating']['bestRating'] : null,
                ];
            }
        }
        $diff = null;
        if (preg_match('~"price_diff_percent"\s*:\s*"?(-?[\d.]+)"?~', $html, $dm) === 1) {
            $diff = (float)$dm[1];
        }
        $risk = $analysts = null;
        if (preg_match('~data-test="investment-stock-parameters"(.{0,8000})~s', $html, $sm) === 1) {
            $txt = self::text($sm[1]);
            if (preg_match('~(Низкий|Средний|Высокий) риск~u', $txt, $r) === 1) {
                $risk = $r[1];
                if (preg_match('~' . preg_quote($r[1], '~') . ' риск\s+(\d+)%~u', $txt, $pct) === 1) {
                    $risk .= ' (' . $pct[1] . '% макс. падение за год)';
                }
            }
            if (preg_match('~Прогноз «(Покупать|Держать|Продавать)»\s*(\d+)\s*/\s*(\d+)~u', $txt, $a) === 1) {
                $analysts = ['verdict' => $a[1], 'buy' => (int)$a[2], 'total' => (int)$a[3]];
            }
        }
        $name = null;
        if (preg_match('~<h1[^>]*>(.*?)</h1>~us', $html, $h) === 1) {
            $name = self::text($h[1]);
        }
        return [
            'ticker' => strtoupper($ticker),
            'name' => $name,
            'price' => $price,
            'price_currency' => 'RUB',
            'price_diff_percent' => $diff,
            'user_rating' => $agg,
            'risk_level' => $risk,
            'analyst_consensus' => $analysts,
        ];
    }

    /** Slug страницы акции по тикеру — из индекса /investment/shares/ (SSR отдаёт неполный список); иначе задай --slug. */
    public const SHARE_SLUGS = ['GAZP' => 'gazprom', 'SBER' => 'sberbank', 'SBERP' => 'sberbank-p', 'USBN' => 'bankyralsib', 'INCB' => 'inkab', 'MGTSP' => 'mgts'];

    /** Slug банка по тикеру (для банков); иначе — как задан. */
    public const BANK_SLUGS = ['SBER' => 'sberbank', 'TCSG' => 'tinkoff-bank', 'VTBR' => 'vtb', 'MOEX' => 'moskovskaya-birzha', 'ALRS' => 'alfabank', 'RSMB' => 'rosselkhozbank', 'IRKT' => null];

    // ------------------------------------------------------------------
    // CLI
    // ------------------------------------------------------------------

    public static function argv(array $argv, array $flags = []): array
    {
        $opt = [];
        $pos = [];
        $n = count($argv);
        for ($i = 1; $i < $n; $i++) {
            $a = $argv[$i];
            if (str_starts_with($a, '--')) {
                $k = substr($a, 2);
                if (in_array($k, $flags, true)) {
                    $opt[$k] = true;
                    continue;
                }
                if (str_contains($k, '=')) {
                    [$k, $v] = explode('=', $k, 2);
                    $opt[$k] = $v;
                    continue;
                }
                $next = $argv[$i + 1] ?? '';
                $opt[$k] = str_starts_with((string)$next, '--') ? '' : $next;
                if ($opt[$k] !== '') {
                    $i++;
                }
            } else {
                $pos[] = $a;
            }
        }
        return [$pos, $opt];
    }

    public static function optString(array $opt, string $key): ?string
    {
        $v = $opt[$key] ?? null;
        return is_string($v) && $v !== '' ? $v : null;
    }

    public static function optInt(array $opt, string $key, int $min, ?int $default = null, ?int $max = null): ?int
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            return $default;
        }
        $range = $max === null ? "целое ≥ {$min}" : "целое {$min}…{$max}";
        if (preg_match('~^-?\d+$~', $v) !== 1 || (int)$v < $min || ($max !== null && (int)$v > $max)) {
            self::fail("--{$key}: ожидалось {$range}, получено «{$v}»");
        }
        return (int)$v;
    }

    public static function slug(string $v, string $key = 'slug'): string
    {
        if (preg_match('~^[a-z0-9][a-z0-9_-]{0,63}$~', $v) !== 1) {
            self::fail("--{$key}: ожидался slug вида sberbank, получено «{$v}»");
        }
        return $v;
    }

    public static function ticker(string $v): string
    {
        $v = strtoupper(trim($v));
        if (preg_match('~^[A-Z0-9][A-Z0-9._-]{0,15}$~', $v) !== 1) {
            self::fail("--ticker: ожидался тикер вида GAZP, получено «{$v}»");
        }
        return $v;
    }

    public static function emit(array $json, int $exit = 0): never
    {
        echo json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
        exit($exit);
    }

    public static function fail(string $error, array $extra = [], int $exit = 1): never
    {
        fwrite(STDERR, 'error: ' . $error . "\n");
        self::emit(['ok' => false, 'error' => $error] + $extra, $exit);
    }

    public static function envelope(string $url, string $operation): array
    {
        return ['ok' => true, 'source' => 'banki-ru', 'operation' => $operation, 'url' => $url, 'fetched_at' => self::nowUtc()];
    }
}
