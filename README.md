# Eniverse Manager 1.6

Główne repozytorium wtyczki WordPress Eniverse Manager. Kod instalacyjny znajduje się w katalogu `eniverse-manager/`. Gałąź `main` jest głównym źródłem kodu. Wersja 1.4, zaakceptowana po testach produkcyjnych, pozostaje w historii Git.

Dokumentacja instalacji i konfiguracji: [README wtyczki](eniverse-manager/README.md). [Pierwotna specyfikacja (historyczna)](docs/specyfikacja-historyczna.md).

## Pakowanie

Utwórz archiwum ZIP zawierające wyłącznie katalog `eniverse-manager/` wraz z jego zawartością. Nie pakuj całego repozytorium ani katalogu `.git`. Aktualizuj istniejącą wtyczkę przez panel WordPressa.

Cennik produkcyjny, dane WordPressa, szablony klientów i klucze API nie są częścią repozytorium. Kalkulator pozostaje w swoim osobnym repozytorium.

## Zmiany 1.5

- Usunięcie dodatkowego potwierdzenia przed zapisaniem zmian cennika.
- Pozostałe zabezpieczenia i moduły bez zmian.
- Kontrola składni 15 PHP i 2 JS; test Chromium offline z symulowanym endpointem: bezpośredni zapis, treść żądania, obsługa błędu i ponowienia, ochrona niezapisanych zmian, potwierdzenia usuwania i przywracania.
- Test produkcyjny 1.4 potwierdzony przez użytkownika; 1.5 wymaga krótkiej kontroli po aktualizacji.

## Zmiany 1.6

- Kalkulatory i Pakiety: wybór Strony internetowe lub E-commerce (zaślepka).
- Informacje i diagnostyka: odczyt ścieżek i pobieranie aktywnych plików.
- Dotychczasowy cennik WWW, mechanizm zapisu, historia oraz moduły szablonów i formularzy bez zmian.
