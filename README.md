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
- Per ogni plugin da gestire: almeno un **tag** o una **release** nel relativo repo Forgejo

---

## Installazione

1. Caricare la cartella `eg-forgejo-updater/` in `wp-content/plugins/`
2. Aggiungere `FORGEJO_ACCESS_TOKEN` in `wp-config.php` (necessario per repo privati)
3. Attivare il plugin da Pannello di controllo > Plugin
4. I plugin con header `Forgejo Plugin URI` o `Gitea Plugin URI` vengono rilevati automaticamente
5. Per gli altri, andare in Plugin > Forgejo Updater e aggiungerli manualmente

---

## Configurazione in wp-config.php

Aggiungere queste righe **prima** della riga `/* That's all, stop editing! */`:

```php
// Token di accesso personale (necessario per repo privati)
define( 'FORGEJO_ACCESS_TOKEN', 'il_tuo_token_qui' );

// URL base dell'istanza Forgejo (opzionale dalla v2.0 - ricavato dall'header del plugin)
define( 'FORGEJO_BASE_URL', 'https://git.esempio.com' );
```

### Note sulla costante FORGEJO_ACCESS_TOKEN

Necessaria per repo privati. Il token viene usato in due punti:

1. Nell'header `Authorization: token xxx` delle chiamate all'API REST Forgejo
2. Nell'header `Authorization: token xxx` della richiesta di download del file ZIP durante l'aggiornamento

Il token viene aggiunto **solo** alle richieste verso URL Forgejo conosciuti (dalla costante `FORGEJO_BASE_URL` e/o dagli header dei plugin). Non viene mai inviato a domini terzi.

### Note sulla costante FORGEJO_BASE_URL

Opzionale dalla versione 2.0. Se i plugin hanno l'header `Forgejo Plugin URI` con URL completo (es. `https://git.esempio.com/owner/repo`), il base URL viene ricavato automaticamente. Resta utile per i plugin aggiunti manualmente senza header.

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

I plugin rilevati automaticamente appaiono nella tabella con sorgente "auto" e non possono essere rimossi dalla lista (basta rimuovere l'header per escluderli).

### Perché in wp-config.php e non nel database

Salvare credenziali nel database WordPress (anche cifrate) le espone potenzialmente a plugin malevoli o a dump del database. `wp-config.php` è al di fuori del webroot in configurazioni standard e non viene mai servito da NGINX/Apache. Questo approccio è compatibile con Redis Object Cache perché non dipende dai transient per le credenziali.

---

## Come funziona il rilevamento degli aggiornamenti

### Flusso completo

```
WordPress scheduler (ogni 12h) o azione manuale
  └── Filtro site_transient_update_plugins
        └── Per ogni plugin registrato:
              └── get_transient(eg_fu_release_{md5(plugin_file)})
                    ├── Cache presente → usa dato cached
                    └── Cache assente  → chiama API Forgejo
                          └── GET /api/v1/repos/{owner}/{repo}/releases/latest
                                └── Confronta tag_name con Version: header del plugin
                                      ├── Versione remota > installata → inietta in $transient->response
                                      └── Versione uguale o inferiore  → rimuove da $transient->response
```

### Frequenza controllo

La cache dei dati di release è salvata come WordPress transient con TTL di **12 ore** (`CACHE_TTL = 43200`). Questo significa:

- Il controllo automatico avviene ogni 12 ore, in sincronia con il ciclo nativo di WordPress
- Andando in Dashboard > Aggiornamenti e cliccando "Controlla di nuovo" si forza un controllo immediato
- Il pulsante "Controlla aggiornamenti ora" nella pagina del plugin svuota esplicitamente tutti i transient

### Confronto versioni

WordPress utilizza internamente `version_compare()` (PHP nativo). I tag Forgejo vengono normalizzati rimuovendo il prefisso `v` con `ltrim($tag, 'v')`, quindi `v1.2.3` e `1.2.3` sono equivalenti.

Formati di tag supportati: `1.2.3`, `v1.2.3`, `1.2`, `v2.0`.

---

## Gestione del file ZIP durante l'aggiornamento

### Asset della release vs zipball automatico

Quando Forgejo crea una release con un tag, genera automaticamente due archivi scaricabili:

- **zipball**: archivio automatico del codice sorgente, con nome cartella tipo `owner-repo-abc1234`
- **asset**: file ZIP caricato manualmente durante la creazione della release

Il plugin preferisce sempre il **primo asset** della release se presente:

```php
$download_url = $body['zipball_url'] ?? '';
if ( ! empty( $body['assets'] ) && ! empty( $body['assets'][0]['browser_download_url'] ) ) {
    $download_url = $body['assets'][0]['browser_download_url'];
}
```

### Problema del nome cartella con lo zipball

Quando WordPress installa un plugin da ZIP, si aspetta che la cartella estratta abbia lo stesso nome dello slug del plugin (es. `eg-fediverso-box/`). Lo zipball automatico di Forgejo estrae in una cartella con nome tipo `emanuelegori-eg-fediverso-box-a1b2c3d/`, causando un'installazione in una cartella sbagliata e la disattivazione del plugin.

Il plugin risolve questo tramite il filtro `upgrader_source_selection` che rinomina la cartella estratta allo slug corretto prima che WordPress completi l'installazione.

### Raccomandazione

Caricare sempre un asset ZIP nella release, con il nome `{slug}-{version}.zip` (es. `eg-fediverso-box-1.2.0.zip`). Il file ZIP deve contenere la cartella del plugin con il nome corretto. In questo caso il filtro `fix_source_folder` non viene applicato perché la cartella ha già il nome giusto.

---

## Aggiunta di un plugin da gestire

Dalla pagina Plugin > Forgejo Updater:

1. Selezionare il plugin dal menu a tendina (mostra tutti i plugin installati non ancora registrati)
2. Inserire l'**owner** del repo Forgejo (il nome utente o organizzazione)
3. Inserire il **nome del repository**
4. Cliccare "Aggiungi plugin"

I dati vengono salvati nell'opzione WordPress `eg_forgejo_updater_plugins` come array associativo:

```php
[
    'eg-fediverso-box/eg-fediverso-box.php' => [
        'owner' => 'emanuelegori',
        'repo'  => 'eg-fediverso-box',
        'name'  => 'EG Fediverso Box',
    ],
    // ...
]
```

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
| `plugins_api` | Updater | Popup "Dettagli versione" nella dashboard |
| `plugin_row_meta` | Updater | Icona Forgejo e link repo nella lista plugin |
| `http_request_args` | Updater | Aggiunta token Authorization per download repo privati |
| `upgrader_source_selection` | Updater | Correzione nome cartella ZIP da zipball |
| `upgrader_process_complete` | Updater | Svuotamento cache dopo aggiornamento completato |
| `admin_menu` | Admin | Registrazione sottomenu in Plugin |
| `admin_post_eg_fu_add` | Admin | Gestione form aggiunta plugin |
| `admin_post_eg_fu_delete` | Admin | Gestione rimozione plugin |
| `admin_post_eg_fu_check` | Admin | Forza controllo aggiornamenti immediato |
| `admin_notices` | Admin | Notifiche feedback operazioni CRUD |

---

## Compatibilità Redis Object Cache

I transient vengono salvati tramite le funzioni native `set_transient()` / `get_transient()` / `delete_transient()` di WordPress. Con Redis Object Cache attivo questi vengono automaticamente memorizzati in Redis senza configurazioni aggiuntive. Non vengono usate query SQL dirette né accessi al database bypass, eliminando il problema di incompatibilità che affliggeva Git Updater.

---

## Creazione di una release su Forgejo

Per ogni nuova versione di un plugin gestito:

1. Aggiornare `Version:` nell'header del file PHP principale del plugin
2. Fare commit e push
3. In Forgejo > Releases > Nuova release:
   - **Tag**: inserire il numero di versione (es. `1.2.0` o `v1.2.0`)
   - **Titolo**: titolo della release
   - **Descrizione**: changelog (verrà mostrato nel popup "Dettagli versione" di WordPress)
   - **Asset**: caricare il file ZIP del plugin (raccomandato, vedi sezione ZIP)
4. Pubblicare la release

Entro 12 ore (o immediatamente cliccando "Controlla aggiornamenti ora") WordPress mostrerà la notifica di aggiornamento disponibile.

---

## Aggiornamento dello stesso EG Forgejo Updater

Questo plugin può gestire se stesso. Dopo averlo aggiunto al repo Forgejo e registrato nella propria lista, si aggiorna esattamente come gli altri.

---

## Licenza

GPL-2.0-or-later
