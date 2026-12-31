# Changelog

Все заметные изменения пакета `zloizaya/yii2-aigateway` документируются в этом файле.
Формат основан на [Keep a Changelog](https://keepachangelog.com/ru/1.1.0/),
версии следуют [Semantic Versioning](https://semver.org/lang/ru/).

## [1.0.0] - 2026-12-31

### Added

- Первый публичный релиз: модуль ИИ-шлюза для Yii2 с OpenAI-совместимыми провайдерами.
- Чат (`AiGateway::chat`), эмбеддинги, каталог моделей, проверка баланса и расчёт стоимости.
- Конфигурация через `configPath`, inline `config` и `params['aigateway']`; API-ключи через переменные окружения `AIGATEWAY_<PROVIDER>_API_KEY` и `AIGATEWAY_API_KEY`.
- Типизированные ошибки `AiGatewayException`, журнал запросов и системные промпты.
- Админка на Bootstrap 5 с доступом по RBAC (`aigateway/manage` по умолчанию).
- Консольные команды `aigateway/providers`, `models-refresh`, `balance`, `cleanup`, `test`.
- Миграции таблиц `{{%ai_*}}` и разрешения RBAC.
- Тесты PHPUnit, статический анализ PHPStan, CI для PHP 8.1–8.4.
