-- MySQL dump 10.13  Distrib 8.4.3, for Win64 (x86_64)
--
-- Host: localhost    Database: gestionale_bnb
-- ------------------------------------------------------
-- Server version	8.4.3

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `camere`
--

DROP TABLE IF EXISTS `camere`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `camere` (
  `ID_Camere` int NOT NULL AUTO_INCREMENT,
  `NomeNumero` varchar(50) NOT NULL,
  `Tipologia` enum('Singola','Doppia','Matrimoniale','Tripla','Suite') NOT NULL,
  `CapienzaMax` tinyint NOT NULL,
  `PrezzoBaseNotte` decimal(10,2) NOT NULL,
  `Descrizione` text,
  `ServiziInclusi` text,
  `StatoPulizia` enum('Pulita','Da pulire','In manutenzione') NOT NULL DEFAULT 'Pulita',
  `Foto` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`ID_Camere`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `camere`
--

LOCK TABLES `camere` WRITE;
/*!40000 ALTER TABLE `camere` DISABLE KEYS */;
INSERT INTO `camere` VALUES (1,'Stanza 101 - Rosa','Doppia',2,75.00,'Accogliente camera doppia con vista sul giardino interno. Silenziosa e luminosa.','Wi-Fi gratuito, Aria condizionata, TV a schermo piatto, Asciugacapelli, Set di cortesia','Pulita','room_rosa.png'),(2,'Stanza 102 - Azzurra','Matrimoniale',2,85.00,'Camera matrimoniale spaziosa con balconcino privato e bagno privato in camera.','Wi-Fi gratuito, Aria condizionata, Minibar, Cassaforte, Balcone','Pulita','room_azzurra.png'),(3,'Stanza 201 - Verde','Tripla',3,110.00,'Camera tripla ideale per famiglie, dotata di un letto matrimoniale e un letto singolo.','Wi-Fi gratuito, Aria condizionata, Scrittoio, TV, Asciugamani extra','Pulita','room_verde.png'),(4,'Suite Imperiale','Suite',4,150.00,'La camera pi├╣ prestigiosa della struttura. Ampia zona giorno, vasca idromassaggio e terrazza panoramica.','Wi-Fi gratuito, Aria condizionata, Vasca Idromassaggio, Terrazza privata, Macchina del Caff├¿, Minibar gratuito','Pulita','room_suite.png'),(5,'Stanza 103 - Gialla','Singola',1,55.00,'Accogliente camera singola decorata con tonalità calde e solari. Include una scrivania da lavoro e garantisce la massima tranquillità.','Wi-Fi gratuito, Aria condizionata, Scrittoio, TV, Asciugacapelli, Set di cortesia','Pulita','room_gialla.png');
/*!40000 ALTER TABLE `camere` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cassa/pagamenti`
--

DROP TABLE IF EXISTS `cassa/pagamenti`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cassa/pagamenti` (
  `ID_Transazione` int NOT NULL AUTO_INCREMENT,
  `ID_Prenotazione` int NOT NULL,
  `DataOraPagamento` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `Tipo` enum('Caparra','Saldo','Rimborso') NOT NULL,
  `Importo` decimal(10,2) NOT NULL,
  `MetodoPagamento` enum('Contanti','Carta','Bonifico','PayPal') NOT NULL,
  PRIMARY KEY (`ID_Transazione`),
  KEY `ID_Prenotazione` (`ID_Prenotazione`),
  CONSTRAINT `cassa/pagamenti_ibfk_1` FOREIGN KEY (`ID_Prenotazione`) REFERENCES `prenotazioni` (`ID_Prenotazione`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cassa/pagamenti`
--

LOCK TABLES `cassa/pagamenti` WRITE;
/*!40000 ALTER TABLE `cassa/pagamenti` DISABLE KEYS */;
INSERT INTO `cassa/pagamenti` VALUES (1,1,'2026-05-15 10:30:00','Caparra',100.00,'Bonifico'),(2,1,'2026-06-04 09:15:00','Saldo',248.00,'Carta'),(3,2,'2026-05-20 18:40:00','Caparra',150.00,'PayPal'),(4,4,'2026-06-05 11:30:00','Caparra',150.00,'Bonifico'),(5,5,'2026-06-01 10:15:00','Caparra',100.00,'PayPal'),(6,5,'2026-06-10 16:30:00','Saldo',144.00,'Carta'),(7,7,'2026-06-11 11:40:00','Caparra',50.00,'PayPal'),(8,4,'2026-06-12 16:20:00','Saldo',614.80,'Carta'),(9,6,'2026-06-15 12:30:00','Caparra',100.00,'Bonifico'),(10,6,'2026-06-15 15:50:00','Saldo',272.00,'Contanti'),(11,2,'2026-06-15 15:50:00','Saldo',778.80,'Carta'),(12,5,'2026-06-15 15:50:00','Rimborso',50.00,'PayPal');
/*!40000 ALTER TABLE `cassa/pagamenti` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `dettagli_prenotazione`
--

DROP TABLE IF EXISTS `dettagli_prenotazione`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `dettagli_prenotazione` (
  `ID_Dettaglio` int NOT NULL AUTO_INCREMENT,
  `ID_Prenotazione` int NOT NULL,
  `ID_Servizio` int NOT NULL,
  `Quantit├á` int NOT NULL DEFAULT '1',
  `PrezzoFinale` decimal(10,2) NOT NULL,
  PRIMARY KEY (`ID_Dettaglio`),
  KEY `ID_Prenotazione` (`ID_Prenotazione`),
  KEY `ID_Servizio` (`ID_Servizio`),
  CONSTRAINT `dettagli_prenotazione_ibfk_1` FOREIGN KEY (`ID_Prenotazione`) REFERENCES `prenotazioni` (`ID_Prenotazione`) ON DELETE CASCADE,
  CONSTRAINT `dettagli_prenotazione_ibfk_2` FOREIGN KEY (`ID_Servizio`) REFERENCES `servizi_extra` (`ID_Servizio`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `dettagli_prenotazione`
--

LOCK TABLES `dettagli_prenotazione` WRITE;
/*!40000 ALTER TABLE `dettagli_prenotazione` DISABLE KEYS */;
INSERT INTO `dettagli_prenotazione` VALUES (1,1,1,6,8.00),(2,1,4,3,15.00),(3,2,5,1,20.00),(4,2,3,1,45.00),(5,4,2,2,10.00),(6,4,5,1,20.00),(7,5,1,4,8.00),(8,6,7,3,10.00);
/*!40000 ALTER TABLE `dettagli_prenotazione` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ospiti`
--

DROP TABLE IF EXISTS `ospiti`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ospiti` (
  `ID_Ospite` int NOT NULL AUTO_INCREMENT,
  `Nome` varchar(50) NOT NULL,
  `Cognome` varchar(50) NOT NULL,
  `TipoDocumento` enum('Carta d''Identit├á','Passaporto','Patente') NOT NULL,
  `NumeroDocumento` varchar(50) NOT NULL,
  `Nazionalit├á` varchar(50) NOT NULL,
  `Telefono` varchar(20) DEFAULT NULL,
  `Email` varchar(100) DEFAULT NULL,
  `DataNascita` date DEFAULT NULL,
  `Indirizzo` varchar(255) DEFAULT NULL,
  `Note` text,
  `DataRegistrazione` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`ID_Ospite`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ospiti`
--

LOCK TABLES `ospiti` WRITE;
/*!40000 ALTER TABLE `ospiti` DISABLE KEYS */;
INSERT INTO `ospiti` VALUES (1,'Mario','Rossi','Carta d\'Identit├á','CA12345BB','Italiana','+39 333 1122334','mario.rossi@email.it','1985-04-12','Via Roma 12, Milano','Ospite abituale, preferisce camere silenziose.','2026-06-10 16:08:06'),(2,'Sarah','Smith','Passaporto','US98765432','Americana','+1 555 987654','sarah.smith@example.com','1990-08-25','123 Broadway, New York','Richiede colazione senza glutine.','2026-06-10 16:08:06'),(3,'Jean','Dupont','Carta d\'Identit├á','FR998877A','Francese','+33 6 12345678','jean.dupont@orange.fr','1978-11-03','Rue de Rivoli 45, Parigi',NULL,'2026-06-10 16:08:06'),(4,'Elena','Bianchi','Patente','U12345678X','Italiana','+39 347 9988776','elena.bianchi@email.it','1995-02-18','Via Dante 8, Firenze','Arriva tardi al check-in.','2026-06-10 16:08:06'),(5,'Hans','M├╝ller','Passaporto','DE11223344','Tedesca','+49 170 5556677','hans.mueller@web.de','1982-06-30','Kaiserstra├ƒe 15, Berlino','Necessita di posto auto.','2026-06-10 16:08:06'),(6,'Luca','Neri','Carta d\'Identit├á','AN554433C','Italiana','+39 345 6677889','luca.neri@email.it','1989-10-12','Via Garibaldi 14, Torino','Ospite viaggio di nozze. Richiede prosecco in camera.','2026-06-10 16:54:34'),(7,'John','Doe','Passaporto','US88776655','Americana','+1 555 443322','john.doe@example.com','1975-05-20','456 Elm St, Boston','Nessuna preferenza.','2026-06-10 16:54:34'),(8,'Liam','Rossi','Carta d\'Identit├á','CA998877D','Italiana','+39 333 990099','rossi.family@email.it','2018-09-05','Via Napoli 5, Roma','Bambino, viaggia con genitori. Necessita culla.','2026-06-10 16:54:34'),(9,'Giulia','Bianchi','Carta d\'Identit├á','AB12345CD','Italiana','+39 347 1122334','giulia.bianchi@email.it','1995-04-18','Via Roma 10, Milano','Nessuna preferenza.','2026-06-11 11:30:00');
/*!40000 ALTER TABLE `ospiti` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `personale`
--

DROP TABLE IF EXISTS `personale`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personale` (
  `ID_Personale` int NOT NULL AUTO_INCREMENT,
  `Nome` varchar(50) NOT NULL,
  `Cognome` varchar(50) NOT NULL,
  `Ruolo` enum('Reception','Housekeeping','Manager') NOT NULL,
  `Telefono` varchar(20) DEFAULT NULL,
  `Email` varchar(100) DEFAULT NULL,
  `Stipendio` decimal(10,2) NOT NULL,
  `DataAssunzione` date NOT NULL,
  PRIMARY KEY (`ID_Personale`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `personale`
--

LOCK TABLES `personale` WRITE;
/*!40000 ALTER TABLE `personale` DISABLE KEYS */;
INSERT INTO `personale` VALUES (1,'Giulia','Verdi','Reception','+39 333 4455667','giulia.verdi@gestionalebnb.it',1400.00,'2025-01-10'),(2,'Francesco','Neri','Housekeeping','+39 334 7788990','francesco.neri@gestionalebnb.it',1200.00,'2025-03-01'),(3,'Chiara','Lupi','Manager','+39 339 1122339','chiara.lupi@gestionalebnb.it',2000.00,'2024-06-01'),(4,'Marco','Gialli','Housekeeping','+39 335 1234567','marco.gialli@gestionalebnb.it',1200.00,'2025-05-15');
/*!40000 ALTER TABLE `personale` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `prenotazioni`
--

DROP TABLE IF EXISTS `prenotazioni`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `prenotazioni` (
  `ID_Prenotazione` int NOT NULL AUTO_INCREMENT,
  `ID_Ospite` int NOT NULL,
  `ID_Camera` int NOT NULL,
  `DataCheckIn` date NOT NULL,
  `DataCheckOut` date NOT NULL,
  `NumeroOspiti` int NOT NULL,
  `Stato` enum('Confermata','Check-In effettuato','Check-out effettuato','Annullata','No-show') NOT NULL DEFAULT 'Confermata',
  `Canale` enum('Diretto','Booking','Airbnb','Expedia','Altro') NOT NULL DEFAULT 'Diretto',
  `NotePrenotazione` text,
  `EsenteTassaSoggiorno` tinyint(1) NOT NULL DEFAULT '0',
  `MotivoCancellazione` varchar(255) DEFAULT NULL,
  `PenaleCancellazione` decimal(10,2) DEFAULT '0.00',
  `ScontoValore` decimal(10,2) NOT NULL DEFAULT '0.00',
  `ScontoTipo` enum('Fisso','Percentuale') NOT NULL DEFAULT 'Fisso',
  `CodicePromo` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`ID_Prenotazione`),
  KEY `ID_Ospite` (`ID_Ospite`),
  KEY `ID_Camera` (`ID_Camera`),
  CONSTRAINT `prenotazioni_ibfk_1` FOREIGN KEY (`ID_Ospite`) REFERENCES `ospiti` (`ID_Ospite`) ON DELETE RESTRICT,
  CONSTRAINT `prenotazioni_ibfk_2` FOREIGN KEY (`ID_Camera`) REFERENCES `camere` (`ID_Camere`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `prenotazioni`
--

LOCK TABLES `prenotazioni` WRITE;
/*!40000 ALTER TABLE `prenotazioni` DISABLE KEYS */;
INSERT INTO `prenotazioni` VALUES (1,1,2,'2026-06-02','2026-06-05',2,'Check-In effettuato','Booking','Richiesta camera silenziosa. Ha pagato la caparra.',0),(2,2,4,'2026-06-04','2026-06-08',2,'Check-out effettuato','Airbnb','Sarah Smith - Ospite USA. Richiesta colazione gluten free.',0),(3,3,1,'2026-05-28','2026-05-31',1,'Check-out effettuato','Diretto','Soggiorno di lavoro terminato con successo.',0),(4,6,4,'2026-06-12','2026-06-15',2,'Check-out effettuato','Diretto','Richiesta bottiglia di prosecco all\'arrivo e late check-out.',0),(5,7,2,'2026-06-10','2026-06-12',2,'Check-In effettuato','Booking','Arrivo previsto alle 15:30. Richiede colazione.',0),(6,8,3,'2026-06-15','2026-06-18',3,'Check-In effettuato','Airbnb','Genitori + bambino di 7 anni (Liam). Richiesta culla.',1),(7,9,1,'2026-06-20','2026-06-22',2,'Confermata','Booking','Richiesta camera silenziosa.',0);
/*!40000 ALTER TABLE `prenotazioni` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `servizi_extra`
--

DROP TABLE IF EXISTS `servizi_extra`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `servizi_extra` (
  `ID_Servizio` int NOT NULL AUTO_INCREMENT,
  `NomeServizio` varchar(100) NOT NULL,
  `Descrizione` text,
  `Costo` decimal(10,2) NOT NULL,
  `Unit├áMisura` enum('a notte','a persona','una tantum') NOT NULL,
  PRIMARY KEY (`ID_Servizio`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `servizi_extra`
--

LOCK TABLES `servizi_extra` WRITE;
/*!40000 ALTER TABLE `servizi_extra` DISABLE KEYS */;
INSERT INTO `servizi_extra` VALUES (1,'Colazione Continentale','Ricco buffet dolce e salato servito in sala comune o in camera.',8.00,'a persona'),(2,'Noleggio Bicicletta','Bicicletta da passeggio per esplorare la citt├á.',10.00,'a persona'),(3,'Navetta Aeroporto','Servizio di transfer privato da/per l\'aeroporto pi├╣ vicino.',45.00,'una tantum'),(4,'Parcheggio Riservato','Posto auto custodito nel garage sotterraneo convenzionato.',15.00,'a notte'),(5,'Bottiglia di Prosecco','Bottiglia di prosecco di benvenuto servita fredda in camera con calici.',20.00,'una tantum'),(6,'Late Check-out','Estensione dell\'orario di rilascio camera fino alle ore 15:00.',25.00,'una tantum'),(7,'Culla / Letto Aggiuntivo','Culla per neonati posizionata in camera prima dell\'arrivo.',10.00,'a notte');
/*!40000 ALTER TABLE `servizi_extra` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `utenti`
--

DROP TABLE IF EXISTS `utenti`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `utenti` (
  `ID` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(64) NOT NULL,
  `ruolo` enum('Manager','Receptionist','Housekeeping') NOT NULL DEFAULT 'Manager',
  PRIMARY KEY (`ID`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `utenti`
--

LOCK TABLES `utenti` WRITE;
/*!40000 ALTER TABLE `utenti` DISABLE KEYS */;
INSERT INTO `utenti` VALUES (1,'admin','240be518fabd2724ddb6f04eeb1da5967448d7e831c08c8fa822809f74c720a9','Manager'),(2,'reception','5145dba3b6bda2d610d2c5c435a1c2481eefd3146b6a7e004ad73f794386e031','Receptionist'),(3,'housekeeping','01ead8eb84fc6cdf0db9b7de73a8f544a1517c2ba96eef420f1fd07736887209','Housekeeping');
/*!40000 ALTER TABLE `utenti` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-06-10 17:16:29
