# Relazione Tecnica di Progetto
## Sistema Gestionale per Bed and Breakfast (PMS B&B)
**Studente:** [Inserisci Nome e Cognome]  
**Data di Consegna:** 15 Giugno 2026  

---

## 1. Introduzione e Obiettivi del Progetto
In questa relazione descrivo la struttura tecnica e le funzionalità del sistema gestionale (PMS - Property Management System) che ho sviluppato per semplificare e automatizzare la gestione quotidiana di un Bed & Breakfast.

L'obiettivo principale del mio progetto è stato quello di creare un'interfaccia centralizzata e intuitiva per lo staff della struttura, coprendo tutte le attività operative più importanti:
* **Gestione Ospiti:** registrazione dei dati anagrafici e consultazione dello storico dei soggiorni.
* **Gestione Camere:** catalogo delle camere con monitoraggio in tempo reale dello stato delle pulizie (pulita, da pulire, in manutenzione).
* **Gestione Personale:** registro dei dipendenti e controllo degli accessi con permessi differenziati in base al ruolo.
* **Servizi Extra:** configurazione dei servizi aggiuntivi (come colazione, noleggio bici, transfer) e addebito in camera.
* **Prenotazioni:** calcolo automatico dei costi totali comprensivo di tasse di soggiorno, tariffe dinamiche stagionali e sconti.
* **Planner Grafico (Tape Chart):** una griglia interattiva per visualizzare a colpo d'occhio la disponibilità e l'occupazione delle camere.
* **Adempimenti di Legge:** generazione automatica del file per il portale Alloggiati Web della Questura e riepilogo delle presenze mensili ISTAT.
* **Report e Ricevute:** monitoraggio dei ricavi (KPI come ADR e RevPAR) e generazione della ricevuta fiscale stampabile.

---

## 2. Scelte Tecnologiche e Sicurezza
Per garantire la massima leggerezza dell'applicazione e facilitare l'esecuzione del codice in ambiente locale (utilizzando server come Laragon o XAMPP), ho scelto di sviluppare l'intero progetto in **PHP puro (senza framework)**. Ho evitato l'uso di librerie esterne complesse o pacchetti scaricati tramite Composer per mantenere l'installazione immediata: basta copiare la cartella ed importare il database.

Durante lo sviluppo ho prestato particolare attenzione alla sicurezza e alle buone pratiche di programmazione web:
* **Prevenzione SQL Injection:** Ho utilizzato esclusivamente i Prepared Statements (query preparate con PDO) per ogni interazione con il database MySQL in cui fossero presenti parametri dinamici.
* **Prevenzione XSS (Cross-Site Scripting):** Tutte le variabili stampate all'interno delle pagine HTML vengono filtrate tramite la funzione `htmlspecialchars()` per evitare l'esecuzione di script non autorizzati.
* **Prevenzione Session Fixation:** Al momento del login, rigenero sempre l'ID di sessione con `session_regenerate_id(true)` per impedire il dirottamento delle sessioni utente.
* **Security Headers:** Ho inserito direttamente nel file di configurazione principale (`config.php`) le intestazioni consigliate per la sicurezza del browser, come `X-Frame-Options: DENY` (anti-clickjacking), `X-Content-Type-Options: nosniff` e `X-XSS-Protection`.
* **Database:** MySQL relazionale, strutturato con vincoli di integrità referenziale e comportamenti a cascata (`ON DELETE CASCADE` o `RESTRICT` dove opportuno) per evitare dati orfani.
* **Interfaccia Web:** Ho utilizzato HTML5 e CSS3 personalizzato (`theme.css`) per lo stile, affiancato da **Bootstrap 5.3** solo per la griglia responsive e l'impaginazione di base.
* **Design e Usabilità:** Mi sono ispirata a un layout moderno e pulito (stile Airbnb), utilizzando il font "Plus Jakarta Sans", icone SVG native leggere ed effetti grafici fluidi (come transizioni e hover). Il colore principale dell'applicazione è il corallo (`#e11d48`).
* **Javascript:** Ho scritto script Javascript in puro Vanilla JS (senza jQuery) per gestire in modo dinamico elementi come la sidebar responsive e la stampa dei documenti.

---

## 3. Struttura del Database
Il database `gestionale_bnb` è composto da 8 tabelle collegate tra loro tramite chiavi esterne (foreign key) per garantire la coerenza dei dati:

1. **`utenti`**: Credenziali e ruoli dello staff abilitato ad accedere al sistema.
   * `ID` (PK, INT Auto Increment)
   * `username` (VARCHAR, UNIQUE)
   * `password` (VARCHAR, salvata come hash SHA-256)
   * `ruolo` (ENUM: 'Manager', 'Receptionist', 'Housekeeping')
2. **`ospiti`**: Anagrafica dettagliata dei clienti.
   * `ID_Ospite` (PK, INT)
   * Contiene i dati anagrafici, i contatti e i documenti necessari per la Questura.
3. **`personale`**: Elenco dei dipendenti della struttura.
   * `ID_Personale` (PK, INT)
   * Memorizza nome, cognome, ruolo dipendente, stipendio e data di assunzione.
4. **`camere`**: Informazioni e caratteristiche delle camere del B&B.
   * `ID_Camere` (PK, INT)
   * Gestisce la tipologia, la capienza massima, la tariffa base e lo stato corrente delle pulizie.
5. **`servizi_extra`**: Servizi aggiuntivi che l'ospite può richiedere.
   * `ID_Servizio` (PK, INT)
   * Definisce nome, costo e unità di misura del servizio (a notte, a persona, una tantum).
6. **`prenotazioni`**: Associazione tra un ospite, una camera e le date di soggiorno.
   * `ID_Prenotazione` (PK, INT)
   * Collega ospiti e camere con date di check-in/out, stato prenotazione, canale di vendita e sconti applicati.
7. **`dettagli_prenotazione`**: Tabella di associazione molti-a-molti per memorizzare i servizi extra addebitati a ciascuna prenotazione.
   * `ID_Dettaglio` (PK, INT)
   * Registra il servizio associato alla prenotazione, storicizzando la quantità e il prezzo applicato in quel momento.
8. **`cassa/pagamenti`**: Registro contabile delle transazioni della struttura.
   * `ID_Transazione` (PK, INT)
   * Traccia acconti (caparra), saldi ed eventuali rimborsi con i relativi metodi di pagamento.

---

## 4. Descrizione delle Pagine e dei Moduli Applicativi

### 4.1. Autenticazione e Permessi (RBAC) in `login.php`
Ho implementato un controllo degli accessi basato sul ruolo dell'utente (Role-Based Access Control):
* **Manager:** Ha accesso completo a tutte le sezioni del gestionale, compresi i report economici, la modifica dei dipendenti e le impostazioni globali.
* **Receptionist:** Gestisce l'operatività di tutti i giorni (prenotazioni, inserimento ospiti, cassa, planner), ma non può visualizzare i report finanziari, le impostazioni o il personale. Se prova ad accedere a queste pagine, viene reindirizzato alla home con un messaggio di errore.
* **Housekeeping:** Ha un accesso minimo. Può soltanto visualizzare lo stato delle pulizie delle camere ed aggiornarlo direttamente nella pagina dedicata, senza poter accedere a dati contabili o prenotazioni.

Per i test e la correzione del progetto, ho già inserito nel database tre profili pronti all'uso:
* **Manager:** username `admin` / password `admin123`
* **Receptionist:** username `reception` / password `reception123`
* **Housekeeping:** username `housekeeping` / password `housekeeping123`

### 4.2. Dashboard Principale (`index.php`)
È il pannello di controllo iniziale. Mostra in tempo reale il tasso di occupazione del giorno, le camere da pulire, gli arrivi e le partenze previsti e gli incassi odierni (nascosti se l'utente non è manager). Include anche una tabella riassuntiva che mostra l'andamento degli incassi e dell'occupazione degli ultimi 7 giorni.

### 4.3. Modulo Ospiti (`pages/ospiti.php`)
Permette la gestione completa dell'anagrafica clienti (creazione, lettura, modifica, eliminazione) con filtri di ricerca rapidi. Cliccando su un ospite è possibile accedere a una pagina di riepilogo (`storico_ospite.php`) che calcola le sue statistiche personali (notti totali, spesa accumulata) e mostra tutte le sue prenotazioni passate.

### 4.4. Planner Prenotazioni (`pages/planner.php`)
È una griglia temporale interattiva (Tape Chart) che mostra graficamente l'occupazione delle camere giorno per giorno. Le prenotazioni attive sono mostrate con barre colorate a seconda dello stato. Ho implementato filtri per cambiare la visualizzazione a 7, 14 o 30 giorni. Cliccando su una casella libera, l'applicazione apre direttamente il modulo per inserire una nuova prenotazione, precompilando la camera e la data di check-in selezionate.

### 4.5. Prevenzione Overbooking ed Esportazione CSV
* **Controllo Disponibilità:** Quando si inserisce o si modifica una prenotazione, il sistema esegue una query per verificare che la camera scelta sia effettivamente libera nelle date indicate, bloccando il salvataggio in caso di sovrapposizioni.
* **Esportazione Dati:** Le prenotazioni possono essere esportate in formato CSV, configurato appositamente per essere aperto correttamente in Excel (con codifica UTF-8 BOM e delimitatore `;`).

### 4.6. Tariffe Dinamiche e Tassa di Soggiorno
* **Calcolo Dinamico:** Il costo del soggiorno viene calcolato giorno per giorno applicando automaticamente delle maggiorazioni: +20% per l'alta stagione (Giugno, Luglio, Agosto, Dicembre) e +15% per le notti del fine settimana (Venerdì e Sabato).
* **Tassa di Soggiorno:** Viene calcolata automaticamente leggendo la tariffa per persona a notte da un file di configurazione JSON (`config_impostazioni.json`). Il sistema esenta automaticamente gli ospiti di età inferiore ai 10 anni ed è possibile esentare manualmente intere prenotazioni se necessario.

### 4.7. Invio Dati Questura e ISTAT (`pages/questura_istat.php`)
* **Alloggiati Web:** Ho creato una funzione per scaricare il file `.txt` formattato secondo lo standard ministeriale a larghezza fissa (127 caratteri), pronto per essere caricato sul portale della Polizia di Stato.
* **Modello ISTAT C72:** Elabora un report mensile delle presenze (suddivise per nazionalità e regione di provenienza degli ospiti) formattato in modo ottimale per la stampa diretta da browser.

### 4.8. Cassa e Generazione Ricevute
* **Pagamenti (`pagamenti_prenotazione.php`):** Gestisce il conto della prenotazione, sommando il costo del soggiorno, i servizi extra consumati e la tassa di soggiorno, e detraendo l'eventuale caparra versata.
* **Stampa Ricevuta (`stampa_ricevuta.php`):** Fornisce una ricevuta fiscale pulita ed elegante. Se il saldo è pari a zero, mostra a schermo il watermark "SALDATA". Il caricamento della pagina avvia automaticamente la finestra di stampa del browser (`window.print()`) per salvare il foglio in PDF o stamparlo.

### 4.9. Report Direzionali (`pages/report.php`)
È una sezione protetta (solo per il Manager) che calcola le performance finanziarie e operative del B&B: ricavi totali, andamento mensile, e tre indicatori chiave del settore alberghiero:
* **ADR (Average Daily Rate):** ricavo medio per camera venduta.
* **RevPAR (Revenue Per Available Room):** ricavo medio calcolato sul totale delle camere disponibili della struttura.
* **Tasso di Occupazione:** percentuale di camere vendute sul totale disponibile.
I grafici relativi ai metodi di pagamento e canali di prenotazione sono generati tramite CSS responsive e tabelle riassuntive pulite.
