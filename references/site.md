# banki.ru: URL, разметка, ограничения

Проверено живьём 2026-12-03.

## URL

- Отзывы банка: `https://www.banki.ru/services/responses/bank/{slug}/`.
- Акция: `https://www.banki.ru/investment/share/{slug}_{TICKER}/`; индекс `/investment/shares/`.
- Форум «Рынок ценных бумаг»: `https://www.banki.ru/forum/?PAGE_NAME=list&FID=5` — JS-приложение
  (api-reforum), в HTML нет тем и сообщений — только headless Chrome.

## Разметка

- Отзывы: `<script type="application/ld+json">` с `@type: Organization`, `aggregateRating`
  (`ratingValue`, `reviewCount`, `bestRating`) и `review[]` (`author`, `datePublished`,
  `description`, `reviewRating.ratingValue`). 25 последних.
- Акция: `@type: Product` с `aggregateRating` (шкала 10 — народный рейтинг);
  `<title>` — «цена GAZP сегодня 137.54 руб»; блок `data-test="investment-stock-parameters"` —
  уровень риска («Средний риск», % макс. падения) и «Прогноз «Покупать» 15/18».

## Слаги

Банки: SBER → sberbank, TCSG → tinkoff-bank, VTBR → vtb, MOEX → moskovskaya-birzha.
Акции: GAZP → gazprom, SBER → sberbank, SBERP → sberbank-p (из SSR-индекса).
Индекс `/investment/shares/` в HTML отдаёт лишь часть списка — остальное задают вручную.

## Ограничения

| Факт | Следствие |
|------|-----------|
| Страницы тяжёлые (0,8–1,2 МБ) | Таймаут 40 с, пауза 0,5 с, не чаще раза в минуту |
| Цена на странице — предыдущее закрытие или с задержкой | Для отчётов — биржа, не Banki.ru |
| Отзывы без `reviewRating` возможны | `rating: null` — читай текст |
| LSRG, SGZH — страница акции не найдена под очевидными слагами | Отказ с подсказкой задать `--slug` |
