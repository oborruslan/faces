# Moldova Faces

Rețea socială moldovenească în PHP și SQLite, inspirată de atmosfera vechiului Faces.md și de funcțiile esențiale ale rețelelor sociale moderne.

## Ce funcționează

- înregistrare prin IP moldovenesc sau număr mobil `+373` verificat;
- autentificare, sesiuni versionate, CSRF și parole stocate cu `password_hash`;
- profil, căutare, prieteni, notificări, mesaje și blocarea utilizatorilor;
- hartă clicabilă a Moldovei, filtrare exactă după localitate și recomandări bazate pe prieteni comuni;
- feed cu postări text, fotografie sau video, comentarii și reacții;
- comentarii filtrate local împotriva injuriilor în română, rusă și engleză, inclusiv forme mascate uzuale;
- bibliotecă personală foto/video;
- setări pentru profil, cont, parolă, sesiuni, confidențialitate și notificări;
- export JSON și ștergerea definitivă a contului;
- „Clasa mea”: camere private cu cod, elevi/profesori, teme, sarcini, anunțuri și fișiere; secțiunea este disponibilă numai conturilor de 13–19 ani;
- avatar clicabil cu vizualizare mare și modificare directă; fundalul profilului acoperă întreaga pagină și acceptă GIF animat până la 20 MB;
- taburi funcționale pentru postări, informații, cunoștințe și fotografii;
- sistem de apreciere a profilurilor: fiecare cont primește exact 3 stele finite, care nu se regenerează și nu pot fi retrase;
- selector de emoji în mesaje și pagină dedicată drepturilor de autor;
- moderare locală pentru text, integrare opțională OpenAI pentru text/imagine și coadă umană;
- toate fotografiile și videoclipurile rămân private până la aprobarea moderatorului;
- fișierele sunt validate după MIME real, dimensiune și structură, redenumite aleator și păstrate în afara directorului public;
- streaming video cu HTTP Range, pentru pornire rapidă și fără descărcarea întregului fișier;
- interfață responsive pentru desktop și mobil.

## Pornire locală

Ai nevoie de PHP 8.2+ cu extensiile `pdo_sqlite`, `mbstring`, `fileinfo` și `openssl`.

Din acest director rulează:

```bash
php -d upload_max_filesize=128M -d post_max_size=132M -S 127.0.0.1:8080 -t public router.php
```

Deschide [http://127.0.0.1:8080](http://127.0.0.1:8080). Baza SQLite și datele demonstrative sunt create automat.

Cont administrator demonstrativ:

```text
admin@faces.local
Demo1234!
```

Toate conturile demo folosesc parola `Demo1234!`.

Cont demonstrativ de elev, pentru testarea secțiunii „Clasa mea”:

```text
elev.md
Demo1234!
```

Conturile adulte nu văd și nu pot accesa direct secțiunea clasei.

## Configurare

Copiază `config.example.php` ca `config.php` și schimbă valorile necesare sau folosește variabile de mediu:

```text
APP_ENV=production
APP_URL=https://comunitatea-ta.md
APP_KEY=o-valoare-lunga-aleatorie
SEED_DEMO=false
TRUST_PROXY_HEADERS=true
ALLOW_LOCAL_REGISTRATION=false
MODERATION_STRICT=true
MODERATION_IMAGE_MANUAL_REVIEW=true
OPENAI_API_KEY=...
```

### Acces din Moldova

În producție, aplicația trebuie pusă în spatele unui proxy de încredere care suprascrie țara conexiunii, de exemplu Cloudflare cu `CF-IPCountry`. Activează `TRUST_PROXY_HEADERS=true` numai în această configurație. Dacă țara nu este confirmată ca `MD`, înregistrarea solicită verificarea unui număr `+373 6x xxx xxx` sau `+373 7x xxx xxx`.

### SMS

Configurează `SMS_API_URL`, `SMS_API_TOKEN` și opțional `SMS_SENDER`. În modul local, dacă furnizorul lipsește, codul OTP este arătat numai în ecranul de dezvoltare.

### Moderare

În `APP_ENV=local`, avatarul și fundalul profilului sunt afișate imediat când `LOCAL_PROFILE_MEDIA_AUTO_APPROVE=true` (valoarea locală implicită). Verificarea formatului, dimensiunii și deciziile automate de blocare rămân active. Setarea este ignorată în producție, unde aprobarea moderatorului continuă normal.

Cu `OPENAI_API_KEY`, textul și imaginile sunt trimise la modelul `omni-moderation-latest`. O decizie automată pozitivă blochează fișierul. O decizie automată negativă nu publică direct fotografia: aceasta intră în coada moderatorului dacă `MODERATION_IMAGE_MANUAL_REVIEW=true`.

Poți folosi în schimb un serviciu propriu prin `MODERATION_ENDPOINT` și `MODERATION_TOKEN`. Dacă furnizorul lipsește sau nu răspunde și `MODERATION_STRICT=true`, conținutul media rămâne `pending`.

Videoclipurile sunt întotdeauna trimise la verificare umană, deoarece filtrul text/imagine nu analizează sigur întregul flux video și audio. Pentru lansare la scară mare, adaugă extragere de cadre, transcriere audio, scanare antivirus și o echipă de moderare cu procedură de contestație.

Imaginile GIF animate sunt de asemenea păstrate în așteptare până când toate cadrele pot fi verificate de un moderator.

### Hartă și drepturi

Conturul hărții este derivat din datele Natural Earth, aflate în domeniul public. Conținutul încărcat rămâne al autorului, iar pagina `/copyright` explică drepturile, permisiunea tehnică de afișare și procedura pentru sesizări.

## Publicare

Configurează `public/` ca document root, HTTPS obligatoriu și drept de scriere pentru:

```text
storage/
storage/uploads/
```

Înainte de lansare:

1. schimbă `APP_KEY` și parola administratorului;
2. setează `SEED_DEMO=false` și pornește cu o bază nouă;
3. configurează proxy-ul de țară, SMS-ul și moderarea;
4. păstrează `MODERATION_STRICT=true`;
5. adaugă scanare antivirus, backup, rate limiting la proxy și monitorizare;
6. publică regulile pentru minori, consimțământ, raportare și contestații.

## Structură

```text
public/                 front controller și active
src/                    autentificare, moderare, clase, media și views
database/schema.sql     schema și indexurile SQLite
storage/uploads/        fișiere private servite doar prin rute autorizate
config.example.php      configurația documentată
COPYRIGHT.md            drepturile proiectului, utilizatorilor și sursa hărții
router.php              router pentru serverul PHP local
```
