# Eniverse Manager 1.6

Wersja 1.6 dodaje wybór kalkulatora (Strony internetowe / E-commerce) oraz sekcję plików w zakładce Informacje i diagnostyka. E-commerce jest zaślepką, a jego planowana ścieżka nie jest odczytywana ani tworzona. Rejestr `modules/pricing/catalog.php` jest punktem rozszerzenia o kolejne dedykowane edytory; ich zapis, walidacja i historia muszą być niezależne. Cennik WWW, jego ścieżka, historia i zabezpieczenia pozostają bez zmian.

Wersja 1.5 usuwa dodatkowe okno potwierdzenia zapisu cennika. Kliknięcie „Zapisz zmiany w cenniku” od razu wysyła żądanie zapisu; potwierdzenia usuwania i przywracania kopii, walidacja, komunikaty powodzenia/błędów oraz ochrona niezapisanych zmian pozostają bez zmian.

Wersja 1.4 integruje Eniverse Templates Manager 2.2.0. Moduły Quote Mail i Cennik kalkulatora oraz wspólny panel pozostają zgodne bajtowo z 1.3. Diagnostyka jest pomocnicza i niezależna od wysyłki lub importu. Obsługiwany jest WordPress pojedynczej witryny (nie multisite).

## Aktualizacja i instalacja

1. Zakończ trwające importy. Zapisz kopię bazy WordPressa, całego `public_html/szablony/` wraz z ukrytymi katalogami, plików wtyczek, uploads i aktywnego `wp-content/eniverse-calculator/websites/pricing.js`. Zachowaj też kopię aktualnego `.htaccess` w `szablony/`.
2. Sprawdź `public_html/szablony/.htaccess`. Jeśli wdrożono już Templates Manager 2.2.0 i odpowiednią konfigurację, nie podmieniaj jej ponownie. W przeciwnym razie użyj dostarczonego wzorca `eniverse-manager/modules/templates/htaccess-szablony-2.2.0.txt` (zmień nazwę na `.htaccess`). Jeżeli plik jest indywidualnie dostosowany, najpierw porównaj reguły i zachowaj konieczne ustawienia hostingu. Nie zmieniaj głównego `.htaccess` WordPressa. Przed przełączeniem wtyczki sprawdź konfigurację na subdomenie.
3. Jeśli Eniverse Manager jest już zainstalowany: Wtyczki → Dodaj nową → Wyślij wtyczkę na serwer → `eniverse-manager-1.6.zip` → zastąp obecną wersję. Jeżeli nadal działają osobne wtyczki, zainstaluj Manager bez aktywowania; wyłącz Templates Manager i Quote Mail, następnie aktywuj Manager. Nie usuwaj starych wtyczek. Contact Form 7 pozostaje aktywny. Nie uruchamiaj równocześnie samodzielnych modułów i Managera.
4. W panelu Szablony sprawdź bibliotekę, klucz ScreenshotOne, podglądy i adresy demo. Projekty już uporządkowane w 2.2.0 nie wymagają ponownego importu ani porządkowania. W przypadku starych projektów można użyć „Migracja demo” → „Uporządkuj katalog”, najpierw dla pojedynczego projektu. Nie uruchamiaj masowego czyszczenia. Katalog prywatny może zostać automatycznie przemianowany z `.etm-private` na `.szablony-private` podczas wejścia administratora, zgodnie z mechanizmem wersji 2.2.0; jeśli oba istnieją, wtyczka zgłosi problem i nie scali ich samodzielnie.
5. Zweryfikuj istniejące dema, galerię kalkulatora, import i wymianę ZIP, generowanie miniatur. Przetestuj formularz ofertowy, PDF Lead i dodatkowego odbiorcę, sprawdź skrzynki. Sprawdź odczyt cen. Diagnostyka nie jest warunkiem wykonania tych operacji.

Nie podmieniaj plików kalkulatora, HTML w Elementorze, formularzy CF7, ustawień SMTP ani `pricing.js`. Paczka nie zawiera cennika i nie tworzy go automatycznie.

## Struktura projektów

- `szablony/<slug>/index.html`, CSS, JS i oryginalne katalogi zasobów.
- Nowe i uporządkowane projekty nie zawierają technicznych katalogów `v-...`, publicznych `.etm-owner` ani per-projektowych `.htaccess` tworzonych przez wtyczkę. Stare projekty mogą nadal je zawierać do czasu ręcznego porządkowania.
- Jedna wspólna konfiguracja `.htaccess` w `szablony/` oraz chroniona konfiguracja katalogu prywatnego. `.szablony-private/` zawiera rejestr własności, blokady, ukryte projekty i awaryjne kopie; nie kasuj go ręcznie. ZIP w Bibliotece mediów pozostaje niezmieniony. Dokumentacja i mapy źródłowe są filtrowane, pliki licencyjne zachowywane zgodnie z importerem 2.2.0.
- Krótkie adresy, identyfikatory WordPressa i format odpowiedzi `/eniverse/v1/templates` zachowane. Dawne wersjonowane URL nie są gwarantowane po uporządkowaniu. ScreenshotOne otrzymuje krótki adres. Wymagana rewalidacja cache na hostingu i sprawdzenie CSP, CORS oraz blokad dostępu do plików prywatnych.

## Cennik

Jedynym aktywnym źródłem cen pozostaje `wp-content/eniverse-calculator/websites/pricing.js`. Mechanizmy zapisu edytora pozostają niezmienione: trzy kopie historyczne, zachowanie ręcznej edycji FTP, walidacja, blokada równoległego zapisu, bezpieczna podmiana pliku. Nowy pakiet wymaga dopisania odpowiedniego boxa HTML. Wyłączenie wtyczki nie cofa cen.

## Rollback

Jeśli używasz już układu 2.2.0, nie wracaj do Managera 1.3/Template Managera 2.1.1 bez równoczesnego odtworzenia kompatybilnego stanu katalogów i metadanych. Bezpieczniejszy powrót z 1.4 to dezaktywacja Managera i ponowne włączenie Templates Manager 2.2.0 oraz Quote Mail 2.0.0 (jeśli wcześniej ich używano). Nie usuwaj danych. Jeżeli konieczny jest powrót do 1.3, odtwórz spójną kopię bazy i katalogu szablonów, wraz z `.htaccess` i ukrytymi katalogami, wykonaną przed zmianą struktury. Uważaj, by nie utracić nowych danych produkcyjnych podczas odtwarzania bazy. Cennik przywróć osobno tylko jeśli był zmieniany.

## Kontrola wersji 1.4

- Na izolowanym WordPressie 7.1.5 / PHP 8.4.28 / SQLite / CF7 6.2.6: 79 zaliczonych kontroli importu, aktualizacji 1.3, zachowania ustawień, migracji katalogu prywatnego, konwersji projektów publicznych i ukrytych, importu ośmiu rzeczywistych ZIP, odrzucenia ZIP z PHP, zachowania poprzednich plików po błędzie, wymiany, filtrowania dokumentacji, zachowania licencji, generowania WebP przez symulowane ScreenshotOne, ukrywania, publikowania, zmiany slugu, usuwania i katalogu REST. Jedno sprawdzenie endpointu Quote Mail miało niepoprawnie zbudowane żądanie testowe; powtórzenie z poprawnym WP_REST_Request oraz trzy kontrole uzupełniające zaliczone (łącznie 83 kontrole). Ostrzeżenie WP-CLI o powtórnej definicji ABSPATH dotyczyło lokalnego wp-config testowego.
- Dwa dodatkowe scenariusze: import przez samodzielny Templates Manager 2.2.0 oraz przełączenie na Manager 1.4 z zachowaniem identycznych metadanych, odpowiedzi REST i dostępności projektu.
- 75 asercji regresji kalkulatora, składnia wszystkich 15 plików PHP i 2 JS; porównanie plików modułów cennika, formularzy i wspólnego panelu z 1.3.
- Nie wykonywano rzeczywistych wysyłek SMTP, połączeń ScreenshotOne, testu wizualnego iframe, ani testu LiteSpeed/dhosting lub PHP 8.3. Testy publikacji sprawdzały pliki i metadane w rzeczywistym WordPressie, nie serwowanie ich przez docelowy serwer HTTP. Wymagana końcowa kontrola na własnym hostingu; nie jest to gwarancja bezbłędnego działania. W ramach testów wydania 1.4 nie zmieniano produkcji ani repozytorium GitHub.

## Wydanie 1.5

Główne repozytorium: https://github.com/TKupidura/Eniverse-Menager-plugin. Wydanie 1.4 zachowano w historii Git jako bazę zaakceptowaną po testach produkcyjnych. Aktualizacja z 1.4 wymaga jedynie podmiany ZIP w panelu WordPressa; nie wymaga zmian katalogów szablonów, konfiguracji ani plików kalkulatora.
