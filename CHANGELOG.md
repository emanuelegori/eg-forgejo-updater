# Changelog

Tutte le modifiche rilevanti al plugin EG Forgejo Updater sono documentate in questo file.

## [1.1.1] - 2026-04-05

### Corretto
- Fix PHP 8 warning: `inject_updates()` gestisce correttamente transient non ancora inizializzato (bool invece di object)
- Fix `fix_source_folder()`: aggiunto controllo null su `$wp_filesystem`
- `handle_add()` ora valida che il plugin esista realmente in `get_plugins()` prima di registrarlo
- `handle_delete()` verifica che il plugin sia nella lista prima di procedere alla rimozione
- Rimosso `Text Domain` inutilizzato dall'header del plugin
- Pagina admin sempre accessibile anche senza `FORGEJO_BASE_URL` (per mostrare istruzioni di configurazione)
- Updater si attiva solo quando `FORGEJO_BASE_URL` e definita (evita registrazione hook inutili)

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
