<?php
/**
 * Офлайн-тесты banki-ru-core: разбор JSON-LD отзывов и страницы акции на фикстурах
 * (2026-12-03), CLI-отказы. Запуск: php tests/shared/client.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require dirname(__DIR__, 2) . '/shared/BankiRuClient.php';

$skill = dirname(__DIR__, 2);
$rev = (string)file_get_contents($skill . '/tests/fixtures/reviews.html');
$sh = (string)file_get_contents($skill . '/tests/fixtures/share.html');
check($rev !== '' && $sh !== '', 'fixtures прочитаны');

$r = BankiRuClient::parseReviews($rev, 300);
check(($r['aggregate']['name'] ?? '') === 'Сбербанк' && abs(($r['aggregate']['rating_value'] ?? 0) - 2.73) < 0.01 && ($r['aggregate']['review_count'] ?? 0) === 11663, 'parseReviews: aggregate');
check(count($r['reviews']) === 25, 'parseReviews: 25 отзывов в JSON-LD');
$first = $r['reviews'][0];
check(($first['author'] ?? '') !== '' && ($first['date'] ?? '') === '2026-12-03' && mb_strlen((string)$first['text'], 'UTF-8') <= 301 && ($first['rating'] ?? 0) > 0, 'parseReviews: author, date, rating, обрезка');
check(!str_contains((string)$first['text'], '&quot;'), 'parseReviews: entity декодированы');
check(BankiRuClient::parseReviews('<html></html>') === ['aggregate' => null, 'reviews' => []], 'parseReviews: без JSON-LD → пусто');

$s = BankiRuClient::parseShare($sh, 'gazp');
check(($s['price'] ?? 0) === 137.54 && ($s['user_rating']['rating_value'] ?? 0) === 9.7 && (float)($s['user_rating']['best_rating'] ?? 0) === 10.0, 'parseShare: цена и народный рейтинг');
check(str_starts_with((string)$s['risk_level'], 'Средний') && $s['analyst_consensus'] === ['verdict' => 'Покупать', 'buy' => 15, 'total' => 18], 'parseShare: риск и консенсус аналитиков');
check(($s['name'] ?? '') !== '' && $s['ticker'] === 'GAZP', 'parseShare: name, ticker в верхнем регистре');
check(BankiRuClient::parseShare('<html></html>', 'x')['price'] === null, 'parseShare: пустая страница → null');
check((BankiRuClient::SHARE_SLUGS['GAZP'] ?? null) === 'gazprom' && (BankiRuClient::BANK_SLUGS['TCSG'] ?? null) === 'tinkoff-bank', 'карты slug');

// CLI-отказы без сети
$run = static function (string $script, string $args) use ($skill): array {
    exec('php ' . escapeshellarg($skill . '/scripts/' . $script) . ' ' . $args . ' 2>/dev/null', $o, $rc);
    return [$rc, implode("\n", $o)];
};
foreach ([
    ['reviews.php', '', '--slug', 'reviews без опций'],
    ['reviews.php', '--ticker GAZP', '--slug', 'reviews: тикер не банка'],
    ['reviews.php', '--slug "bad slug"', '--slug', 'reviews плохой slug'],
    ['reviews.php', '--slug sberbank --limit 0', '--limit', 'reviews limit 0'],
    ['share.php', '', '--ticker', 'share без опций'],
    ['share.php', '--ticker LSRG', '--slug', 'share: неизвестный slug'],
    ['share.php', '--ticker GAZP --slug Bad_Slug', '--slug', 'share плохой slug'],
    ['share.php', 'positional', 'позиционных', 'share позиционный'],
] as [$script, $args, $needle, $label]) {
    [$rc, $out] = $run($script, $args);
    check($rc === 1 && str_contains($out, '"ok": false') && str_contains($out, $needle), $label);
}

testFinish('shared/client');
