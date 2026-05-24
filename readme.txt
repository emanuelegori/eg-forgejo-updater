=== EG Forgejo Updater ===
Contributors: emanuelegori
Tags: forgejo, updater, git, self-hosted, aggiornamenti
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 2.6.9
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Aggiornamenti automatici per plugin WordPress ospitati su un'istanza Forgejo self-hosted.

== Description ==

EG Forgejo Updater permette di aggiornare automaticamente i plugin WordPress ospitati su un'istanza Forgejo self-hosted, direttamente dalla dashboard di WordPress.

Sostituto leggero di Git Updater: nessun banner pubblicitario, nessun problema di compatibilita con Redis Object Cache, token salvato in wp-config.php una volta sola.

= Funzionalita =

* Rilevamento automatico aggiornamenti dalle release Forgejo
* Supporto repo pubblici e privati (con token di accesso)
* Pagina di amministrazione con stato aggiornamenti in tempo reale
* Cache intelligente con transient WordPress (TTL 12 ore)
* Correzione automatica nome cartella ZIP da zipball
* Icona Forgejo nella lista plugin con link diretto al repository
* Pienamente compatibile con Redis Object Cache

= Requisiti =

* WordPress 6.0 o superiore
* PHP 8.0 o superiore
* Istanza Forgejo accessibile via HTTPS
* Almeno una release con tag nel repo Forgejo per ogni plugin gestito

== Installation ==

1. Caricare la cartella `eg-forgejo-updater/` in `wp-content/plugins/`
2. Aggiungere in `wp-config.php`:

`define( 'FORGEJO_BASE_URL', 'https://git.esempio.com' );`

Per repo privati aggiungere anche:

`define( 'FORGEJO_ACCESS_TOKEN', 'il_tuo_token' );`

3. Attivare il plugin da Plugin > Plugin installati
4. Andare in Plugin > Forgejo Updater e aggiungere i plugin da gestire

== Frequently Asked Questions ==

= Perche le credenziali sono in wp-config.php e non nel database? =

Salvare credenziali nel database WordPress le espone a plugin malevoli o dump del database. wp-config.php e al di fuori del webroot in configurazioni standard e non viene mai servito dal web server.

= E compatibile con Redis Object Cache? =

Si. I transient vengono gestiti tramite le funzioni native di WordPress che funzionano trasparentemente con Redis.

= Come si crea una release su Forgejo? =

Andare in Releases > Nuova release nel repository Forgejo. Inserire un tag numerico (es. 1.2.0 o v1.2.0), un titolo, il changelog nella descrizione, e opzionalmente caricare il file ZIP del plugin come asset.

= Ogni quanto vengono controllati gli aggiornamenti? =

Ogni 12 ore automaticamente, oppure immediatamente cliccando "Controlla aggiornamenti ora" nella pagina del plugin.

== Changelog ==

= 2.6.0 - 2026-05-24 =
* Changed: "Installa plugin da Forgejo" sostituisce il vecchio form manuale
* Added: flusso a due step con anteprima e conferma prima dell'installazione
* Added: verifica header Forgejo Plugin URI prima di procedere
* Added: installazione tramite Plugin_Upgrader nativo WordPress

= 2.5.0 =
* Popup dettagli mostra tutte le sezioni del readme.txt (Installation, FAQ, Privacy Policy, Credits, ecc.)
* Fix: sezioni FAQ e Installation non venivano mostrate (dati scartati nel transient)
* Sezioni sconosciute vengono incluse automaticamente

= 2.4.0 =
* Supporto readme.txt in formato Markdown (## Sezione) oltre al formato WordPress (== Sezione ==)
* Parsing automatico: grassetto, liste ordinate/non ordinate, blocchi codice, link
* Rilevamento automatico del formato

= 2.3.1 =
* I plugin gestiti mostrano "Visualizza dettagli" (popup) invece di "Visita il sito del plugin"
* Iniettato slug nei dati plugin tramite filtro all_plugins

= 2.3.0 =
* Popup "Visualizza dettagli" ora mostra descrizione, changelog, requisiti e FAQ dal readme.txt del repo
* Aggiunta lettura e parsing automatico del readme.txt in formato WordPress
* Sezioni supportate: Description, Installation, FAQ, Changelog

= 2.2.2 =
* Aggiunto Author URI

= 2.2.1 =
* Fix: "Controlla aggiornamenti ora" svuota cache di tutti i plugin (auto + manuali)

= 2.2.0 =
* Rimossa chiamata a /releases/latest: una sola chiamata API per plugin
* Dimezzate le chiamate HTTP, migliorata performance

= 2.1.0 =
* Versione remota letta direttamente dal file sorgente sul branch (come Git Updater)
* Non servono release o tag: basta aggiornare Version e fare push
* Supporto header Primary Branch
* Una sola chiamata API per plugin

= 2.0.0 =
* Auto-discovery: rileva plugin con header Forgejo Plugin URI o Gitea Plugin URI
* Compatibilita completa con header Git Updater
* Fallback ai tag quando non ci sono release formali
* FORGEJO_BASE_URL diventa opzionale
* Colonna sorgente (auto/manuale) nella tabella admin

= 1.1.1 =
* Fix PHP 8 warning su transient non inizializzato
* Fix controllo null su wp_filesystem
* Validazione esistenza plugin prima della registrazione
* Pagina admin sempre accessibile per mostrare stato configurazione
* Updater attivo solo con FORGEJO_BASE_URL definita

= 1.1.0 =
* Aggiunta pagina di amministrazione sotto Plugin > Forgejo Updater
* Aggiunta tabella stato aggiornamenti per ogni plugin gestito
* Aggiunto pulsante "Controlla aggiornamenti ora"
* Aggiunto form per aggiungere e rimuovere plugin
* Aggiunta validazione input e logging errori API
* Aggiunto file uninstall.php

= 1.0.0 =
* Prima versione
* Rilevamento automatico aggiornamenti da release Forgejo
* Supporto repo pubblici e privati
* Cache con transient WordPress
* Correzione nome cartella ZIP
