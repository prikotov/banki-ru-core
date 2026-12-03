# AGENTS.md — для ИИ-агентов, разрабатывающих этот репозиторий

## Что это за проект

**banki-ru-core** — навык для ИИ-агентов: отзывы о банке и страница акции на Banki.ru.

Назначение файлов:

- `SKILL.md` — агенту-пользователю: когда применять, как действовать, что получится.
- `README.md` — человеку: зачем навык нужен, как установить и настроить.
- `AGENTS.md` — агенту-разработчику: архитектура, контракты вывода, правила разработки.
- `CHANGELOG.md` — история улучшений: проблема → решение.
- `references/site.md` — URL, разметка, слаги, ограничения; обновлять при изменении сайта.
- `shared/BankiRuClient.php` — HTTP, разбор JSON-LD, CLI.

Навык локальный: не публикуется на GitHub, поля `package` нет. Устанавливается
симлинком в `.agents/skills/` проекта-потребителя.

## Архитектура

```
scripts/                 — reviews.php, share.php
shared/                  — BankiRuClient.php: http(), jsonLd(), parseReviews(), parseShare(), CLI
references/site.md       — карта сайта
tests/                   — docs/, shared/client.php; run.php
tests/fixtures/          — reviews.html (JSON-LD), share.html (title + JSON-LD + блок параметров)
.github/workflows/ci.yml — CI: `php -l` + `php tests/run.php`
```

Контракт вывода: результат — JSON в stdout (`ok: true`, `source: banki-ru`,
`operation`, `url`, `fetched_at`); ошибки — в stderr и в JSON (`ok: false`, `error`,
`usage`/`hint`); код 0/1.

Контракт парсеров: на вход — HTML, на выход — массив полей; без сети, тестируются
на фикстурах (фикстуры — вырезки живых страниц, а не выдумка).

## Правила разработки

- Read-only: никаких отзывов, голосований, POST на сайт.
- Новые слаги — только проверенные живьём; заносить в `SHARE_SLUGS`/`BANK_SLUGS`.
- PHP 8.4+; composer — только когда без него не решить.
- Офлайн-тесты (`php tests/run.php`) и `php -l` должны проходить до коммита.
- После правки SKILL.md пересчитай `hash` (`php <skill-dir>/scripts/hash.php --write`
  в skill-creator) и обнови `version`, `updated` и верхнюю запись CHANGELOG.
