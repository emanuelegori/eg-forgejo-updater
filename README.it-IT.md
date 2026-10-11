# EG Forgejo Updater

Plugin WordPress minimale per aggiornare automaticamente plugin ospitati su un'istanza Forgejo self-hosted.

Sostituto leggero di Git Updater: nessun banner pubblicitario, nessun problema di compatibilità con Redis, token salvato in `wp-config.php` una volta sola.

---

## Struttura del progetto

```
eg-forgejo-updater/
├── eg-forgejo-updater.php            # Bootstrap, header plugin, include classi
├── uninstall.php                     # Pulizia dati alla disinstallazione
├── index.php                         # Protezione directory listing
├── readme.txt                        # Readme formato standard WordPress
├── CHANGELOG.md                      # Storico modifiche
├── LICENSE                           # GPL-2.0-or-later
└── includes/
    ├── class-eg-forgejo-api.php      # Client API REST Forgejo
    ├── class-eg-forgejo-updater.php  # Hook WordPress per rilevamento e installazione aggiornamenti
    ├── class-eg-forgejo-admin.php    # Pagina di amministrazione (sottomenu Plugin)
    └── index.php                     # Protezione directory listing
```

---

## Requisiti

- WordPress 6.0 o superiore
- PHP 8.0 o superiore (usa typed properties e named arguments)
- Istanza Forgejo accessibile via HTTPS dall'host WordPress
- Per ogni plugin da gestire: una **release** nel relativo repo Forgejo è consigliata (senza release gli aggiornamenti arrivano dal branch primario)

---

## Installazione

1. Caricare la cartella `eg-forgejo-updater/` in `wp-content/plugins/`
2. Aggiungere `FORGEJO_ACCESS_TOKEN` in `wp-config.php` (necessario per repo privati)
3. Attivare il plugin da Pannello di controllo > Plugin
4. I plugin con header `Forgejo Plugin URI` o `Gitea Plugin URI` vengono rilevati automaticamente
5. Per installare altri plugin da Forgejo, usare la funzione integrata descritta di seguito

---

## Configurazione in wp-config.php

Aggiungere queste righe **prima** della riga `/* That's all, stop editing! */`:

```php
// Token di accesso personale (necessario per repo privati)
define( 'FORGEJO_ACCESS_TOKEN', 'il_tuo_token_qui' );

// URL base dell'istanza Forgejo (opzionale dalla v2.0 - ricavato dall'header del plugin)
define( 'FORGEJO_BASE_URL', 'https://git.esempio.com' );
```

### Come creare FORGEJO_ACCESS_TOKEN

1. Accedere all'istanza Forgejo con il proprio account
2. Andare in **Impostazioni → Applicazioni → Gestisci token di accesso**
3. Creare un nuovo token con i seguenti permessi:
   - **Repository → Lettura** (per leggere file raw e scaricare ZIP)
   - Tutto il resto: Nessun accesso
4. Copiare il token generato e incollarlo in `wp-config.php`

Non serve un account amministratore: è sufficiente l'account proprietario dei repository da gestire.

### Note sulla costante FORGEJO_ACCESS_TOKEN

Necessaria per repo privati. Il token viene usato in due punti:

1. Nell'header `Authorization: token xxx` delle chiamate all'API REST Forgejo
2. Nell'header `Authorization: token xxx` della richiesta di download del file ZIP durante l'aggiornamento

Il token viene aggiunto **solo** alle richieste verso URL Forgejo conosciuti (dalla costante `FORGEJO_BASE_URL` e/o dagli header dei plugin). Non viene mai inviato a domini terzi.

### Note sulla costante FORGEJO_BASE_URL

**Deprecata.** L'header `Forgejo Plugin URI` deve sempre contenere l'URL completo del repository (es. `https://git.esempio.com/owner/repo`) — il base URL viene ricavato automaticamente da lì. Definire `FORGEJO_BASE_URL` in `wp-config.php` non è necessario e lega il plugin a un URL specifico, compromettendo la portabilità in caso di cambio istanza Forgejo.

## Auto-discovery dei plugin

Dalla versione 2.0 il plugin rileva automaticamente i plugin da gestire leggendo l'header del file PHP principale. Sono supportati due header, compatibili con Git Updater:

```php
/**
 * Plugin Name: Il Mio Plugin
 * Forgejo Plugin URI: https://git.esempio.com/owner/il-mio-plugin
 */
```

oppure:

```php
/**
 * Plugin Name: Il Mio Plugin
 * Gitea Plugin URI: https://git.esempio.com/owner/il-mio-plugin
 */
```

Se `FORGEJO_BASE_URL` e definita, si puo usare anche il formato breve:

```php
 * Forgejo Plugin URI: owner/il-mio-plugin
```

I plugin rilevati automaticamente non possono essere rimossi dalla lista (basta rimuovere l'header per escluderli); il tooltip della colonna Sorgente dice se un plugin è stato rilevato dall'header o installato dal form.

### Plugin presenti anche su WordPress.org

Quando un plugin gestito viene pubblicato nella directory di WordPress.org, l'updater si fa da parte: la scheda "Visualizza dettagli" e gli aggiornamenti arrivano da WordPress.org. Nella tabella admin la colonna Sorgente mostra `WordPress.org` e la colonna Repository punta alla pagina del plugin su WordPress.org.

- **Rilevamento**: legge il transient `update_plugins` riempito dal controllo aggiornamenti di WordPress; una voce con `id = w.org/plugins/<slug>` indica un plugin della directory. Nessuna chiamata in più per i plugin che non ci sono.
- **Omonimie**: WordPress.org abbina i plugin solo per slug della cartella. L'updater si fa da parte solo se la riga `Contributors:` del `readme.txt` installato ha almeno un nome in comune con i contributor del plugin su WordPress.org (`plugins/info/1.2`, in cache una settimana). Altrimenti il plugin resta su Forgejo e la colonna Stato mostra "Slug occupato su WordPress.org".
- **Interruttore manuale**: il pulsante "Usa Forgejo" riporta un plugin della directory su Forgejo (salvato in `eg_forgejo_updater_channels`); "Automatico" annulla la scelta.

### Perché in wp-config.php e non nel database

Salvare credenziali nel database WordPress (anche cifrate) le espone potenzialmente a plugin malevoli o a dump del database. `wp-config.php` è al di fuori del webroot in configurazioni standard e non viene mai servito da NGINX/Apache. Questo approccio è compatibile con Redis Object Cache perché non dipende dai transient per le credenziali.

---

## Come funziona il rilevamento degli aggiornamenti

### Flusso completo

```
WordPress scheduler (ogni 12h) o azione manuale
  └── Filtro site_transient_update_plugins
        └── Per ogni plugin con header Forgejo/Gitea Plugin URI:
              └── get_transient(eg_fu_release_{md5(plugin_file)})
                    ├── Cache presente → usa dato cached
                    └── Cache assente  → chiama API Forgejo (2 chiamate)
                          └── GET /api/v1/repos/{owner}/{repo}/releases/latest
                                ├── Release trovata → versione da tag_name, pacchetto = primo .zip allegato
                                │     └── GET …/raw/readme.txt?ref={tag}
                                ├── HTTP 404 (nessuna release) → ripiego sul branch primario
                                │     ├── GET …/raw/{file}.php?ref={branch} → parsa "Version:"
                                │     └── GET …/raw/readme.txt?ref={branch}
                                └── Altro errore (401/403, 5xx, rete) → nessun ripiego, compare in Stato
                                      ├── Versione remota > installata → inietta in $transient->response
                                      └── Versione uguale o inferiore  → rimuove da $transient->response
```

### Frequenza controllo

La cache dei dati di versione e salvata come WordPress transient con TTL di **12 ore** (`CACHE_TTL = 43200`). Questo significa:

- Il controllo automatico avviene ogni 12 ore, in sincronia con il ciclo nativo di WordPress
- Andando in Dashboard > Aggiornamenti e cliccando "Controlla di nuovo" si forza un controllo immediato
- Il pulsante "Controlla aggiornamenti ora" nella pagina del plugin svuota esplicitamente tutti i transient

### Confronto versioni

WordPress utilizza internamente `version_compare()` (PHP nativo). La versione remota è il tag dell'ultima release senza la `v` iniziale (`v2.13.0` → `2.13.0`). Solo per i repo senza release viene letta dall'header `Version:` del file PHP principale sul branch primario.

---

## Gestione del file ZIP durante l'aggiornamento

### Download dell'archivio

Il plugin scarica il primo ZIP allegato all'ultima release:

```
https://git.esempio.com/owner/repo/releases/download/v2.13.0/repo.zip
```

Se la release non ha uno ZIP allegato usa l'archivio del tag (`archive/v2.13.0.zip`). Per un repo senza release, l'archivio del branch primario (`archive/main.zip`).

Per una data versione tutti i siti ricevono gli stessi file: i commit arrivati sul branch dopo una release non vengono distribuiti fino alla release successiva.

### Problema del nome cartella

La cartella dentro lo ZIP non sempre corrisponde allo slug del plugin (es. `eg-fediverso-box/`): gli archivi di Forgejo usano il nome del repo, e lo ZIP di una release vecchia può portare il nome che il repo aveva allora. WordPress si aspetta che la cartella estratta abbia lo stesso nome dello slug.

Il plugin risolve questo tramite il filtro `upgrader_source_selection` che rinomina la cartella estratta allo slug corretto prima che WordPress completi l'installazione.

---

## Installare un plugin da Forgejo

EG Forgejo Updater permette di installare qualsiasi plugin pubblico ospitato su Forgejo direttamente da WordPress, senza scaricare zip, senza FTP, senza upload manuale.

### Come fare

1. Vai su **Plugin → Forgejo Updater**
2. Nella sezione **"Installa plugin da Forgejo"**, incolla l'URL del repository
3. Clicca **"Verifica e continua"**
4. Il plugin esegue una checklist automatica:
   - Formato URL valido
   - Istanza Forgejo/Gitea riconosciuta
   - Repository raggiungibile
   - File PHP principale trovato
   - Header `Plugin Name` e `Version` presenti
   - Header `Forgejo Plugin URI` presente (necessario per gli aggiornamenti automatici)
5. Se tutti i controlli passano, viene mostrata un'anteprima con nome, versione e autore
6. Clicca **"Installa plugin"** per procedere
7. Attiva il plugin dalla lista plugin

Una volta installato, il plugin viene rilevato automaticamente dall'auto-discovery e riceverà gli aggiornamenti come tutti gli altri.

### Aggiunta tramite header (auto-discovery)

Per i plugin già installati con l'header nel file PHP principale:

```php
 * Forgejo Plugin URI: https://git.emanuelegori.uno/emanuelegori/repotest
 * Primary Branch: main
```

Il plugin viene rilevato automaticamente al caricamento della pagina, senza nessuna configurazione aggiuntiva.

---

## Icona Forgejo nella lista plugin

Nella pagina Plugin > Plugin installati, ogni plugin gestito da questo updater mostra un link aggiuntivo nella riga delle meta informazioni (sotto il nome e la descrizione), con il logo Forgejo e un link diretto al repository.

Il logo SVG è incorporato inline nel PHP (`get_forgejo_svg()`), senza file di asset separati e senza richieste HTTP aggiuntive.

---

## Hook WordPress utilizzati

| Hook | Classe | Scopo |
|---|---|---|
| `plugins_loaded` | bootstrap | Inizializzazione classi |
| `site_transient_update_plugins` | Updater | Iniezione dati aggiornamento nel ciclo nativo WP |
| `plugins_api` | Updater | Popup "Dettagli versione" nella dashboard (lasciato a WordPress per i plugin della directory) |
| `plugin_row_meta` | Updater | Icona Forgejo e link repo nella lista plugin |
| `http_request_args` | Updater | Aggiunta token Authorization per download repo privati |
| `upgrader_source_selection` | Updater | Correzione nome cartella ZIP da zipball |
| `upgrader_process_complete` | Updater | Svuotamento cache dopo aggiornamento completato |
| `admin_menu` | Admin | Registrazione sottomenu in Plugin |
| `admin_post_eg_fu_preview` | Admin | Verifica URL repo e checklist compatibilità |
| `admin_post_eg_fu_install` | Admin | Installazione plugin da zip Forgejo |
| `admin_post_eg_fu_delete` | Admin | Rimozione plugin dalla lista |
| `admin_post_eg_fu_check` | Admin | Forza controllo aggiornamenti immediato |
| `admin_post_eg_fu_channel` | Admin | Canale per plugin: automatico o forzato su Forgejo |
| `admin_notices` | Admin | Notifiche feedback operazioni |

---

## Compatibilità Redis Object Cache

I transient vengono salvati tramite le funzioni native `set_transient()` / `get_transient()` / `delete_transient()` di WordPress. Con Redis Object Cache attivo questi vengono automaticamente memorizzati in Redis senza configurazioni aggiuntive. Non vengono usate query SQL dirette né accessi al database bypass, eliminando il problema di incompatibilità che affliggeva Git Updater.

---

## Pubblicare una nuova versione

Per ogni nuova versione di un plugin gestito:

1. Aggiornare `Version:` nell'header del file PHP principale del plugin
2. Fare commit e push sul branch primario
3. Pubblicare su Forgejo una release con tag `v` + versione (es. `v2.13.0`) e lo ZIP del plugin allegato. Un workflow CI può farlo a ogni push che cambia la versione.

Entro 12 ore (o immediatamente cliccando "Controlla aggiornamenti ora") WordPress mostrerà la notifica di aggiornamento disponibile. Senza release il plugin continua ad aggiornarsi dal branch.

---

## Aggiornamento dello stesso EG Forgejo Updater

Questo plugin gestisce se stesso grazie all'header `Forgejo Plugin URI` nel proprio file principale. Si aggiorna esattamente come gli altri plugin.

---

## Licenza

GPL-2.0-or-later
