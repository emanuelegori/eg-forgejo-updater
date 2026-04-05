# Changelog

Tutte le modifiche rilevanti al plugin EG Forgejo Updater sono documentate in questo file.

## [1.1.0] - 2026-04-05

### Aggiunto
- Pagina di amministrazione sotto Plugin > Forgejo Updater
- Tabella con stato aggiornamenti per ogni plugin gestito
- Pulsante "Controlla aggiornamenti ora" per forzare il controllo immediato
- Form per aggiungere e rimuovere plugin dalla lista
- Pannello stato configurazione (FORGEJO_BASE_URL e token)
- Pulsante aggiornamento diretto dalla tabella quando disponibile
- Icona Forgejo SVG inline nella riga dei plugin gestiti
- Validazione input owner/repo con regex
- Logging errori API nel log di WordPress
- File uninstall.php per pulizia dati alla disinstallazione
- Header Requires at least e Requires PHP

## [1.0.0] - 2026-04-05

### Aggiunto
- Rilevamento automatico aggiornamenti da release Forgejo
- Supporto repo pubblici e privati (con token in wp-config.php)
- Cache release con transient WordPress (TTL 12 ore)
- Correzione automatica nome cartella ZIP da zipball
- Compatibilita con Redis Object Cache
- Supporto asset caricati manualmente nelle release
