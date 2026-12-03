<?php
/**
 * banki-ru-core / share — страница акции на Банки.ру: цена и изменение, народный
 * рейтинг пользователей (шкала 10), уровень риска, консенсус аналитиков.
 *
 * php scripts/share.php --ticker GAZP [--slug gazprom]
 * Slug — транслит названия в URL; для известных тикеров подставляется сам, иначе задай --slug
 * (список страниц: https://www.banki.ru/investment/shares/).
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/BankiRuClient.php';

$usage = 'php scripts/share.php --ticker GAZP [--slug gazprom]';
[$pos, $opt] = BankiRuClient::argv($argv);
if ($pos !== []) {
    BankiRuClient::fail('share.php не принимает позиционных аргументов', ['usage' => $usage]);
}
$ticker = BankiRuClient::ticker(BankiRuClient::optString($opt, 'ticker') ?? '');
$slug = BankiRuClient::optString($opt, 'slug') ?? BankiRuClient::SHARE_SLUGS[$ticker] ?? null;
if ($slug === null) {
    BankiRuClient::fail("неизвестен slug страницы акции для {$ticker} — задай --slug", ['usage' => $usage, 'known' => BankiRuClient::SHARE_SLUGS, 'hint' => 'найди страницу на https://www.banki.ru/investment/shares/ и возьми slug из URL']);
}
$slug = BankiRuClient::slug($slug);
$url = BankiRuClient::baseUrl() . '/investment/share/' . $slug . '_' . $ticker . '/';
$html = BankiRuClient::get($url);
$r = BankiRuClient::parseShare($html, $ticker);
if ($r['price'] === null && $r['user_rating'] === null) {
    BankiRuClient::fail('страница акции не разобрана — нет цены и рейтинга', ['url' => $url, 'hint' => 'возможен другой slug: задай --slug']);
}
BankiRuClient::emit(BankiRuClient::envelope($url, 'share') + $r + ['slug' => $slug]);
