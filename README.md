# LDAP AD Disabled Users Sync (ldapadsync)

Приложение для **Nextcloud**, которое синхронизирует статус блокировки учётных записей Active Directory со статусом пользователей в Nextcloud.

> Nextcloud app that syncs the Active Directory account status (`userAccountControl` / ACCOUNTDISABLE) with the enabled/disabled state of Nextcloud users.

## Возможности

- Проверяет атрибут `userAccountControl` (бит `ACCOUNTDISABLE`, `0x2`) для всех LDAP-пользователей Nextcloud.
- Заблокирован в AD → пользователь **отключается в Nextcloud** (`setEnabled(false)`): теряет доступ, исчезает из шаринга; файлы и данные сохраняются.
- Опционально **включает обратно** пользователей, разблокированных в AD.
- Поддержка **нескольких LDAP/AD-подключений** (s01, s02, …) — конфигурация определяется автоматически.
- Режим **«только отчёт»** (dry-run): показывает, кого отключило бы, ничего не меняя.
- **Whitelist** — UID-исключения, которые никогда не отключаются.
- **Страница настроек** в админке: интервал фоновой проверки (1–24 ч), режимы, исключения, кнопка «Запустить сейчас», журнал последнего запуска с именами кандидатов.
- **Фоновая задача** — автоматическая синхронизация по расписанию через cron Nextcloud.
- **Консольная команда** `occ ldapadsync:run` с флагами `--dry-run` и `--enable-back`.
- **Мультиязычность**: русский и английский (язык берётся из настроек пользователя Nextcloud, запасной — английский).

## Требования

- Nextcloud 30–34 (протестировано на Nextcloud Hub 26 Spring / 34.0.5)
- Приложение `user_ldap` (LDAP user and group backend), настроенное на Active Directory
- PHP ≥ 8.1

## Установка

```bash
# распаковать в каталог приложений (apps/, extra-apps/ и т.п.)
unzip ldapadsync.zip -d /path/to/nextcloud/apps/ldapadsync/
chown -R www-data:www-data /path/to/nextcloud/apps/ldapadsync

# включить
sudo -u www-data php occ app:enable ldapadsync
```

## Использование

### Веб-интерфейс

**Администрирование → LDAP AD Sync**

Рекомендуемый порядок первого запуска:

1. Включить **«Только отчёт»** (Report only).
2. Нажать **«Запустить проверку сейчас»**.
3. Сверить список кандидатов (отображаемое имя + UID) с заблокированными учётками в AD.
4. Снять режим отчёта и запустить боевой прогон.

### Консоль

```bash
# посмотреть, кого отключило бы, без изменений
sudo -u www-data php occ ldapadsync:run --dry-run

# боевой прогон по сохранённым настройкам
sudo -u www-data php occ ldapadsync:run

# с включением обратно разблокированных в AD
sudo -u www-data php occ ldapadsync:run --enable-back
```

## Как это работает

1. Список LDAP-пользователей читается из таблицы `ldap_user_mapping` (uid → DN) — её наполняет штатный `user_ldap`.
2. Для каждого DN читается `userAccountControl` напрямую из AD (через каждую настроенную LDAP-конфигурацию — подходит и для схемы «несколько лесов AD»).
3. Установлен бит `ACCOUNTDISABLE` → пользователь отключается в Nextcloud. Снят → (опционально) включается обратно.

Приложение **не удаляет** пользователей и их данные. Полная зачистка «осиротевших» учёток — штатными средствами Nextcloud: `occ ldap:show-remnants` → `occ user:delete`.

## Структура

```
appinfo/     метаданные, маршруты
js/          скрипт страницы настроек
l10n/        переводы (ru)
lib/         логика: сервис синхронизации, команда occ, фоновая задача,
             настройки, контроллер
templates/   шаблон страницы настроек
img/         иконка приложения
```

## Лицензия

AGPLv3
