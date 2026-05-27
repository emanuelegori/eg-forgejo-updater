=== EG Forgejo Updater ===
Contributors: emanuelegori
Tags: forgejo, gitea, updater, self-hosted, aggiornamenti
Requires at least: 6.0
Tested up to: 7.0
Requires PHP: 8.0
Stable tag: 2.8.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Aggiornamenti automatici e installazione di plugin WordPress ospitati su Forgejo, direttamente dalla dashboard.

== Description ==

EG Forgejo Updater permette di installare e aggiornare automaticamente i plugin WordPress ospitati su un'istanza Forgejo self-hosted, senza scaricare zip, senza FTP, senza upload manuale.

Sostituto leggero di Git Updater: nessun banner pubblicitario, nessun problema di compatibilita con Redis Object Cache, token salvato in wp-config.php una volta sola.

= Installazione plugin da Forgejo =

La funzione principale del plugin: installa qualsiasi plugin pubblico ospitato su Forgejo in tre passi.

1. Copia l'URL del repository (es. https://git.emanuelegori.uno/emanuelegori/repotest)
2. Incollalo nella sezione "Installa plugin da Forgejo" e clicca "Verifica e continua"
3. Il plugin esegue una checklist automatica e mostra un'anteprima con nome, versione e autore
4. Clicca "Installa plugin" per completare

Nessun zip da scaricare. Nessun FTP. Nessun upload manuale.

= Aggiornamenti automatici =

I plugin con header Forgejo Plugin URI nel file PHP principale vengono rilevati automaticamente e aggiornati come i plugin del repository ufficiale WordPress.

= Altre funzionalita =

- Rilevamento automatico plugin tramite header (auto-discovery)
- Supporto repo pubblici e privati (con token di accesso)
- Checklist di compatibilita con 7 controlli prima dell'installazione
- Pagina amministrazione con versione installata e remota per ogni plugin
- Cache intelligente con transient WordPress (TTL 12 ore)
- Icona Forgejo nella lista plugin con link diretto al repository
- Popup "Visualizza dettagli" con changelog e readme dal repo
- Compatibile con Redis Object Cache

= Requisiti =

- WordPress 6.0 o superiore
- PHP 8.0 o superiore
- Istanza Forgejo o Gitea accessibile via HTTPS

== Installation ==

1. Caricare la cartella `eg-forgejo-updater/` in `wp-content/plugins/`
2. Attivare il plugin da Plugin > Plugin installati
3. Per repo privati, aggiungere in `wp-config.php`:

`define( 'FORGEJO_ACCESS_TOKEN', 'il_tuo_token' );`

4. Andare in Plugin > Forgejo Updater per installare plugin da Forgejo o verificare lo stato degli aggiornamenti

= Come creo il token FORGEJO_ACCESS_TOKEN? =

Nell'istanza Forgejo: Impostazioni > Applicazioni > Gestisci token di accesso. Creare un token con permesso Repository: Lettura, tutto il resto su Nessun accesso. Non serve un account amministratore.

= Configurazione opzionale =

`FORGEJO_BASE_URL` e deprecata. L'header `Forgejo Plugin URI` deve sempre contenere l'URL completo del repository — il base URL viene ricavato automaticamente. Definire questa costante lega il plugin a un URL specifico e compromette la portabilita in caso di cambio istanza Forgejo.

== Frequently Asked Questions ==

= Come installo un plugin da Forgejo? =

Vai su Plugin > Forgejo Updater, incolla l'URL del repository nella sezione "Installa plugin da Forgejo" e clicca "Verifica e continua". Il plugin controlla la compatibilita e mostra un'anteprima prima di procedere.

= Il plugin da installare deve rispettare dei requisiti? =

Si. Il file PHP principale deve chiamarsi come il repository (es. repotest/repotest.php) e deve contenere gli header Plugin Name, Version e Forgejo Plugin URI. Quest'ultimo e necessario per ricevere gli aggiornamenti automatici.

= Perche le credenziali sono in wp-config.php e non nel database? =

Salvare credenziali nel database WordPress le espone a plugin malevoli o dump del database. wp-config.php e al di fuori del webroot in configurazioni standard e non viene mai servito dal web server.

= E compatibile con Redis Object Cache? =

Si. I transient vengono gestiti tramite le funzioni native di WordPress che funzionano trasparentemente con Redis.

= Ogni quanto vengono controllati gli aggiornamenti? =

Ogni 12 ore automaticamente, oppure immediatamente cliccando "Controlla aggiornamenti ora" nella pagina del plugin.

= Serve creare release o tag su Forgejo per ogni versione? =

No. La versione remota viene letta direttamente dall'header Version: del file PHP sul branch principale. Basta aggiornare la versione e fare push.

== Changelog ==

= 2.7.0 - 2026-05-25 =
* Changed: readme.txt e README.md aggiornati con documentazione della nuova funzione di installazione

= 2.6.9 - 2026-05-25 =
* Fixed: HTTP 401 su /api/v1/version ora riconosciuto come istanza Forgejo valida con token errato

= 2.6.6 - 2026-05-25 =
* Added: verifica istanza Forgejo/Gitea tramite /api/v1/version nella checklist

= 2.6.5 - 2026-05-25 =
* Added: step separato "Repository raggiungibile" con messaggi chiari per utenti non tecnici

= 2.6.3 - 2026-05-24 =
* Fixed: checklist invisibile per conflitto maiuscole nella chiave transient

= 2.6.1 - 2026-05-24 =
* Added: checklist di verifica step-by-step nel form installazione

= 2.6.0 - 2026-05-24 =
* Changed: nuova funzione installazione plugin da URL Forgejo con anteprima e conferma
* Added: flusso a due step con checklist compatibilita
* Added: installazione tramite Plugin_Upgrader nativo WordPress

= 2.5.0 =
* Popup dettagli mostra tutte le sezioni del readme.txt

= 2.4.0 =
* Supporto readme.txt in formato Markdown

= 2.3.0 =
* Popup "Visualizza dettagli" con descrizione, changelog e FAQ dal readme.txt

= 2.2.0 =
* Rimossa chiamata a /releases/latest: una sola chiamata API per plugin

= 2.1.0 =
* Versione remota letta dal file sorgente sul branch — non servono release o tag

= 2.0.0 =
* Auto-discovery: rileva plugin con header Forgejo Plugin URI o Gitea Plugin URI

= 1.0.0 =
* Prima versione

== Upgrade Notice ==

= 2.7.0 =
Documentazione aggiornata. Nessuna modifica al codice.

= 2.6.0 =
Nuova funzione: installa plugin da Forgejo direttamente da WordPress incollando l'URL del repository.

= 2.1.0 =
Non servono piu release o tag su Forgejo: basta aggiornare Version nell'header e fare push.

== Privacy Policy ==

EG Forgejo Updater contatta solo l'istanza Forgejo configurata per recuperare versioni e scaricare aggiornamenti. Il token di accesso viene inviato esclusivamente verso URL Forgejo conosciuti. Nessun dato viene inviato a servizi terzi.
