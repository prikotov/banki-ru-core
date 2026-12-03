<?php
/**
 * banki-ru-core / reviews — отзывы клиентов о банке: народный рейтинг (средняя
 * оценка, число отзывов) и последние отзывы с датой, автором, текстом и оценкой.
 *
 * php scripts/reviews.php --slug sberbank [--ticker SBER] [--limit 25] [--max-text 600]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/BankiRuClient.php';

$usage = 'php scripts/reviews.php --slug sberbank [--ticker SBER] [--limit 25] [--max-text 600]';
[$pos, $opt] = BankiRuClient::argv($argv);
if ($pos !== []) {
    BankiRuClient::fail('reviews.php не принимает позиционных аргументов', ['usage' => $usage]);
}
$slug = BankiRuClient::optString($opt, 'slug');
$ticker = BankiRuClient::optString($opt, 'ticker');
if ($slug === null && $ticker !== null) {
    $slug = BankiRuClient::BANK_SLUGS[strtoupper(BankiRuClient::ticker($ticker))] ?? null;
    if ($slug === null) {
        BankiRuClient::fail("для тикера {$ticker} нет слага банка — задай --slug", ['usage' => $usage, 'known' => BankiRuClient::BANK_SLUGS]);
    }
}
if ($slug === null) {
    BankiRuClient::fail('нужен --slug или --ticker банка', ['usage' => $usage]);
}
$slug = BankiRuClient::slug($slug);
$limit = BankiRuClient::optInt($opt, 'limit', 1, 25, 100);
$maxText = BankiRuClient::optInt($opt, 'max-text', 0, 600, 5000);
$url = BankiRuClient::baseUrl() . '/services/responses/bank/' . $slug . '/';
$r = BankiRuClient::parseReviews(BankiRuClient::get($url), $maxText);
if ($r['aggregate'] === null) {
    BankiRuClient::fail('JSON-LD с рейтингом не найден — банк или страница недоступны', ['url' => $url]);
}
BankiRuClient::emit(BankiRuClient::envelope($url, 'reviews') + [
    'slug' => $slug, 'aggregate' => $r['aggregate'], 'total_in_page' => count($r['reviews']),
    'count' => min(count($r['reviews']), $limit), 'reviews' => array_slice($r['reviews'], 0, $limit),
]);
