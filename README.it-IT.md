# EG Forgejo Updater

Plugin WordPress che installa e aggiorna plugin ospitati sulle tue istanze Forgejo o Gitea, una o più contemporaneamente, con i token di accesso tenuti in `wp-config.php`.

Sviluppo, release e segnalazioni sono su [Forgejo](https://git.emanuelegori.uno/emanuelegori/eg-forgejo-updater). Il repository GitHub è un mirror in sola lettura.

---

## Struttura del progetto

```
eg-forgejo-updater/
├── eg-forgejo-updater.php            # Bootstrap, header plugin, include classi
├── uninstall.php                     # Pulizia dati alla disinstallazione
├── index.php                         # Protezione directory listing
├── readme.txt                        # Readme formato standard WordPress
├── changelog.txt                     # Changelog delle versioni precedenti alla 3.0.0
├── CHANGELOG.md                      # Diario di sviluppo (fuori dal pacchetto)
├── LICENSE                           # GPL-2.0-or-later
└── includes/
    ├── class-eg-forgejo-updater-api.php    # Client API REST Forgejo e mappa dei token
    ├── class-eg-forgejo-updater.php        # Hook WordPress per rilevamento e installazione aggiornamenti
    ├── class-eg-forgejo-updater-admin.php  # Pagina di amministrazione (sottomenu Plugin)
    ├── class-eg-forgejo-updater-health.php # Test e sezione in Salute del sito
    └── index.php                           # Protezione directory listing
```

---

## Requisiti

- WordPress 6.0 o superiore
- PHP 8.0 o superiore (usa typed properties e named arguments)
- Istanze Forgejo o Gitea accessibili via HTTPS dall'host WordPress
- Per ogni plugin da gestire: una **release** nel relativo repo Forgejo è consigliata (senza release gli aggiornamenti arrivano dal branch primario)

---

## Installazione

1. Scaricare `eg-forgejo-updater.zip` dall'[ultima release](https://git.emanuelegori.uno/emanuelegori/eg-forgejo-updater/releases/latest) e caricarlo da Pannello di controllo > Plugin > Aggiungi nuovo > Carica plugin
2. Aggiungere `EG_FORGEJO_UPDATER_TOKENS` in `wp-config.php` (necessario per repo privati)
3. Attivare il plugin da Pannello di controllo > Plugin
4. I plugin con header `Forgejo Plugin URI` o `Gitea Plugin URI` vengono rilevati automaticamente
5. Per installare altri plugin da Forgejo, usare la funzione integrata descritta di seguito

> Usare lo ZIP della release, non il pulsante "Download ZIP" di GitHub: quell'archivio contiene gli ultimi commit invece dell'ultima release, in una cartella chiamata `eg-forgejo-updater-main/`.

---

## Configurazione in wp-config.php

Aggiungere un token di accesso per ogni istanza **prima** della riga `/* That's all, stop editing! */`:

```php
define( 'EG_FORGEJO_UPDATER_TOKENS', array(
    'https://git.esempio.com'   => 'token_di_questa_istanza',
    'https://codice.esempio.org' => 'token_dell_altra_istanza',
) );
```

Le chiavi sono l'indirizzo https di ogni istanza; percorso, maiuscole e slash finale vengono ignorati, una porta diversa da 443 va scritta (`https://git.esempio.com:8443`). Le voci con chiave `http://` o token vuoto vengono ignorate e segnalate nella pagina del plugin. I repository pubblici non hanno bisogno di una voce.

### Come creare un token di accesso

1. Accedere all'istanza Forgejo con il proprio account
2. Andare in **Impostazioni → Applicazioni → Gestisci token di accesso**
3. Creare un nuovo token con i seguenti permessi:
   - **Repository → Lettura** (per leggere file raw e scaricare ZIP)
   - Tutto il resto: Nessun accesso
4. Copiare il token generato e incollarlo in `wp-config.php`

Non serve un account amministratore: è sufficiente l'account proprietario dei repository da gestire.

### Dove vanno i token

Ogni token viaggia nell'header `Authorization: token xxx`:

1. delle chiamate all'API REST Forgejo fatte dal plugin verso quell'istanza
2. del download del pacchetto da installare o aggiornare, quando arriva da quell'istanza

Il confronto è esatto su schema, host e porta: un token non viene mai inviato a un'altra istanza, nemmeno se l'header di un plugin punta altrove. Il filtro `http_request_args` lo aggiunge solo agli URL dei pacchetti scelti dall'updater, quindi le richieste degli altri plugin verso la stessa istanza restano anonime. Quando il token c'è, i redirect sono disattivati, perché WordPress inoltrerebbe l'header `Authorization` anche alla destinazione del redirect.

### Aggiornare dalla 2.x

`FORGEJO_ACCESS_TOKEN` non viene più letta: spostarne il valore in `EG_FORGEJO_UPDATER_TOKENS` prima di aggiornare, poi toglierla (la pagina del plugin lo ricorda finché resta definita). `FORGEJO_BASE_URL` e il formato breve `owner/repo` nell'header non sono più usati da questo plugin; la costante va lasciata se serve a un altro plugin.

## Auto-discovery dei plugin

Il plugin rileva i plugin da gestire leggendo l'header del file PHP principale. Sono supportati due header; il valore è sempre l'URL completo del repository:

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

I plugin rilevati automaticamente non possono essere rimossi dalla lista (basta rimuovere l'header per escluderli); il tooltip della colonna Sorgente dice se un plugin è stato rilevato dall'header o installato dal form.

### Istanze che non generano archivi

I ripieghi (`archive/{tag}.zip` per una release senza ZIP, `archive/{branch}.zip` per un repo senza release) dipendono dalla capacità dell'istanza di generare archivi. Alcune non ci riescono: forgejo.it (Forgejo 15.0.3), per esempio, risponde HTTP 500 a ogni richiesta `/archive/`. Il controllo della versione funziona lo stesso, quindi l'errore si vede solo al download dell'aggiornamento. Su un'istanza così, allegare lo ZIP del plugin a ogni release.

### Eliminare un plugin

L'ultima colonna ha un cestino per i plugin disattivati. Apre la pagina di conferma standard di WordPress (`plugins.php?action=delete-selected`), che elenca i file ed esegue l'`uninstall.php` del plugin: vengono cancellate anche le sue impostazioni. I plugin attivi mostrano un cestino grigio (prima vanno disattivati); EG Forgejo Updater stesso e gli utenti senza il permesso `delete_plugins` non hanno il cestino.

### Data di installazione

Sotto la versione installata, la tabella mostra quando il plugin è stato installato o aggiornato l'ultima volta su questo sito, nel formato data del sito (l'ora è nel tooltip). La data è quella di modifica del file principale del plugin, quindi non costa richieste; cambia se il file viene modificato a mano, e un plugin copiato conservando le date dei file (`rsync -a`, `git clone`) mostra la data della copia d'origine.

### Salute del sito

Strumenti > Salute del sito ha un test, "Plugin aggiornati da Forgejo", che elenca cosa impedisce gli aggiornamenti e cosa fare:

- indirizzo del repository illeggibile o che inizia con `http://`
- token rifiutato o mancante, repository non trovato
- release con tag e `Version:` diversi
- cartelle dei plugin in cui WordPress non può scrivere (saltato se WordPress aggiorna via FTP o SSH)
- copie nella cartella sbagliata, due copie dallo stesso repository, resti di aggiornamenti interrotti

La scheda Informazioni mostra versione e stato di ogni plugin, errori temporanei compresi. Entrambi leggono le risposte in cache e non inviano richieste. Il testo del pulsante di copia non contiene gli indirizzi dei repository.

### Plugin presenti anche su WordPress.org

Quando un plugin gestito viene pubblicato nella directory di WordPress.org, l'updater si fa da parte: la scheda "Visualizza dettagli" e gli aggiornamenti arrivano da WordPress.org. Nella tabella admin la colonna Sorgente mostra `WordPress.org` e la colonna Repository punta alla pagina del plugin su WordPress.org.

- **Rilevamento**: legge il transient `update_plugins` riempito dal controllo aggiornamenti di WordPress; una voce con `id = w.org/plugins/<slug>` indica un plugin della directory. Nessuna chiamata in più per i plugin che non ci sono.
- **Omonimie**: WordPress.org abbina i plugin solo per slug della cartella. L'updater si fa da parte solo se la riga `Contributors:` del `readme.txt` installato ha almeno un nome in comune con i contributor del plugin su WordPress.org (`plugins/info/1.2`, in cache una settimana). Altrimenti il plugin resta su Forgejo e la colonna Stato mostra "Slug occupato su WordPress.org".
- **Interruttore manuale**: il pulsante "Usa Forgejo" riporta un plugin della directory su Forgejo (salvato in `eg_forgejo_updater_channels`); "Usa WordPress.org" annulla la scelta.

### Perché in wp-config.php e non nel database

I token in `wp-config.php` restano fuori dai dump e dai backup del database, non si possono leggere né modificare dall'amministrazione di WordPress e non dipendono dai transient o dalla cache a oggetti.

---

## Come funziona il rilevamento degli aggiornamenti

### Flusso completo

```
WordPress scheduler (ogni 12h) o azione manuale
  └── Filtro site_transient_update_plugins
        └── Per ogni plugin con header Forgejo/Gitea Plugin URI:
              └── get_transient(eg_forgejo_updater_release_{md5(plugin_file)})
                    ├── Cache presente → usa dato cached
                    └── Cache assente  → chiama API Forgejo (2-3 chiamate)
                          └── GET /api/v1/repos/{owner}/{repo}/releases/latest
                                ├── Release trovata → versione da tag_name, pacchetto = primo .zip allegato
                                │     ├── Tag ≠ versione installata → GET …/raw/{file}.php?ref={tag} → confronta "Version:" col tag
                                │     └── GET …/raw/readme.txt?ref={tag}
                                ├── HTTP 404 (nessuna release) → ripiego sul branch primario
                                │     ├── Senza header Primary Branch → GET /api/v1/repos/{owner}/{repo} → branch predefinito
                                │     ├── GET …/raw/{file}.php?ref={branch} → parsa "Version:"
                                │     └── GET …/raw/readme.txt?ref={branch}
                                └── Altro errore (401/403, 5xx, rete) → nessun ripiego, compare in Stato
                                      ├── Versione remota > installata → inietta in $transient->response
                                      └── Versione uguale o inferiore, o tag ≠ "Version:" → $transient->no_update
```

### Frequenza controllo

La cache dei dati di versione e salvata come WordPress transient con TTL di **12 ore** (`CACHE_TTL = 43200`). Questo significa:

- Il controllo automatico avviene ogni 12 ore, in sincronia con il ciclo nativo di WordPress
- Andando in Dashboard > Aggiornamenti e cliccando "Controlla di nuovo" si forza un controllo immediato
- Il pulsante "Controlla aggiornamenti ora" nella pagina del plugin svuota esplicitamente tutti i transient

Se un'istanza non risponde entro 5 secondi, non viene più contattata per 5 minuti. Gli errori temporanei restano in cache 5 minuti invece di 12 ore.

### Confronto versioni

WordPress utilizza internamente `version_compare()` (PHP nativo). La versione remota è il tag dell'ultima release senza la `v` iniziale (`v2.13.0` → `2.13.0`). Solo per i repo senza release viene letta dall'header `Version:` del file PHP principale sul branch primario.

Il tag e l'header `Version:` devono coincidere. Se sono diversi WordPress riproporrebbe lo stesso aggiornamento all'infinito: il plugin non lo propone e la colonna Stato mostra "Tag e versione diversi".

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

In Bacheca > Aggiornamenti i plugin gestiti mostrano l'icona `images/icon.svg`, servita dal tuo sito: nessuna richiesta parte verso WordPress.org o verso il repository.

---

## Hook WordPress utilizzati

| Hook | Classe | Scopo |
|---|---|---|
| `plugins_loaded` | bootstrap | Inizializzazione classi |
| `site_transient_update_plugins` | Updater | Iniezione dati aggiornamento nel ciclo nativo WP |
| `plugins_api` | Updater | Popup "Dettagli versione" nella dashboard (lasciato a WordPress per i plugin della directory) |
| `plugin_row_meta` | Updater | Icona Forgejo e link repo nella lista plugin |
| `http_request_args` | Updater | Aggiunta del token dell'istanza ai download dei pacchetti scelti dall'updater |
| `upgrader_source_selection` | Updater | Correzione nome cartella ZIP da zipball |
| `upgrader_process_complete` | Updater | Svuotamento cache dopo aggiornamento completato |
| `admin_menu` | Admin | Registrazione sottomenu in Plugin |
| `admin_post_eg_forgejo_updater_preview` | Admin | Verifica URL repo e checklist compatibilità |
| `admin_post_eg_forgejo_updater_install` | Admin | Installazione plugin da zip Forgejo |
| `admin_post_eg_forgejo_updater_delete` | Admin | Rimozione plugin dalla lista |
| `admin_post_eg_forgejo_updater_check` | Admin | Forza controllo aggiornamenti immediato |
| `admin_post_eg_forgejo_updater_channel` | Admin | Canale per plugin: automatico o forzato su Forgejo |
| `admin_notices` | Admin | Notifiche feedback operazioni |
| `current_screen` | Admin | Footer della pagina del plugin (`admin_footer_text`, `update_footer`) |

---

## Compatibilità Redis Object Cache

I transient vengono salvati tramite le funzioni native `set_transient()` / `get_transient()` / `delete_transient()` di WordPress. Con Redis Object Cache attivo questi vengono automaticamente memorizzati in Redis senza configurazioni aggiuntive. Non vengono usate query SQL dirette.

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
