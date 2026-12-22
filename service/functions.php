<?php

if (!defined('APP_INIT')) {
    http_response_code(403);
    exit;
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/cars/functions.php';


/*
 * Szervizkönyvek adatkönyvtára
 */
define(
    'SERVICE_DATA_DIR',
    $_SERVER['DOCUMENT_ROOT'] . '/data/service/'
);


/*
 * Bejelentkezett felhasználó ID-ja
 */
function getCurrentUserId(): ?string
{
    if (
        !isset($_SESSION['user_id']) ||
        !is_numeric($_SESSION['user_id'])
    ) {
        return null;
    }

    $userId = (int)$_SESSION['user_id'];

    if ($userId <= 0) {
        return null;
    }

    return (string)$userId;
}


/*
 * Bejelentkezés ellenőrzése
 */
function requireLogin(): string
{
    $userId = getCurrentUserId();

    if ($userId === null) {
        denyAccess();
    }

    return $userId;
}


/*
 * Saját autó lekérése ID alapján
 *
 * Kizárólag az aktuális felhasználó autói között keres.
 */
function getServiceCar(
    int $carId,
    ?int $targetUserId = null
): ?array
{
    if ($carId <= 0) {
        return null;
    }

    if ($targetUserId !== null) {

        $allCars = loadUserCarsData();

        $cars = $allCars[(string)$targetUserId] ?? [];

    } else {

        $cars = getUserCars();

    }

    foreach ($cars as $car) {
        if (
            isset($car['id']) &&
            (int)$car['id'] === $carId
        ) {
            return $car;
        }
    }

    return null;
}

/*
 * Autó ellenőrzése
 *
 * Ha az autó nem létezik vagy nem a felhasználóhoz tartozik,
 * hozzáférés megtagadva.
 */
function requireServiceCar(
    int $carId,
    ?int $targetUserId = null
): array
{
    requireLogin();

    $car = getServiceCar(
        $carId,
        $targetUserId
    );

    if ($car === null) {
        denyAccess();
    }

    return $car;
}

/*
 * Szervizkönyv fájl útvonala
 *
 * Az ID-k egész számmá alakítása megakadályozza,
 * hogy a fájlútvonalba tetszőleges karakter kerüljön.
 */
function getServiceFile(string $userId, int $carId): string
{
    $userId = (string)(int)$userId;
    $carId = (int)$carId;

    return SERVICE_DATA_DIR
        . '/'
        . $userId
        . '/'
        . $carId
        . '.json';
}


/*
 * Szervizkönyv könyvtár létrehozása
 */
function ensureServiceDirectory(string $userId): bool
{
    $userId = (string)(int)$userId;

    if ((int)$userId <= 0) {
        return false;
    }

    $directory =
        SERVICE_DATA_DIR
        . '/'
        . $userId;

    if (is_dir($directory)) {
        return true;
    }

    return mkdir(
        $directory,
        0750,
        true
    );
}


/*
 * Üres szervizkönyv szerkezete
 */
function getEmptyServiceData(int $carId): array
{
    return [
        'car_id' => $carId,
        'entries' => []
    ];
}


/*
 * Szervizkönyv adatainak alapvető szerkezeti ellenőrzése
 *
 * Nem engedünk át tetszőleges JSON-struktúrát.
 */
function validateServiceData(
    array $data,
    int $carId
): bool {

    /*
     * car_id kötelező
     */
    if (
        !isset($data['car_id']) ||
        !is_numeric($data['car_id']) ||
        (int)$data['car_id'] !== $carId
    ) {
        return false;
    }


    /*
     * entries kötelező és tömb kell legyen
     */
    if (
        !isset($data['entries']) ||
        !is_array($data['entries'])
    ) {
        return false;
    }


    /*
     * Bejegyzések ellenőrzése
     */
    foreach ($data['entries'] as $entry) {

        if (!is_array($entry)) {
            return false;
        }


        /*
         * Kötelező mezők
         */
        if (
            !isset($entry['id']) ||
            !is_numeric($entry['id'])
        ) {
            return false;
        }


        if (
            !isset($entry['date']) ||
            !is_string($entry['date']) ||
            $entry['date'] === ''
        ) {
            return false;
        }


        if (
            !isset($entry['title']) ||
            !is_string($entry['title']) ||
            $entry['title'] === ''
        ) {
            return false;
        }


        /*
         * km opcionális,
         * de ha létezik, egész számnak kell lennie.
         */
        if (
            isset($entry['km']) &&
            $entry['km'] !== '' &&
            (
                !is_numeric($entry['km']) ||
                (int)$entry['km'] < 0
            )
        ) {
            return false;
        }


        /*
         * description opcionális
         */
        if (
            isset($entry['description']) &&
            !is_string($entry['description'])
        ) {
            return false;
        }


        /*
         * type
         */
        if (
            !isset($entry['type']) ||
            !in_array(
                $entry['type'],
                ['simple', 'detailed'],
                true
            )
        ) {
            return false;
        }


        /*
         * items
         */
        if (
            !isset($entry['items']) ||
            !is_array($entry['items'])
        ) {
            return false;
        }


        /*
         * Költségek
         */
        if (
            !isset($entry['labor_cost']) ||
            !is_numeric($entry['labor_cost']) ||
            (float)$entry['labor_cost'] < 0
        ) {
            return false;
        }


        if (
            !isset($entry['total_cost']) ||
            !is_numeric($entry['total_cost']) ||
            (float)$entry['total_cost'] < 0
        ) {
            return false;
        }


        /*
         * Alkatrész tételek
         */
        foreach ($entry['items'] as $item) {

            if (!is_array($item)) {
                return false;
            }


            if (
                !isset($item['part_number']) ||
                !is_string($item['part_number'])
            ) {
                return false;
            }


            if (
                !isset($item['name']) ||
                !is_string($item['name']) ||
                $item['name'] === ''
            ) {
                return false;
            }


            if (
                !isset($item['quantity']) ||
                !is_numeric($item['quantity']) ||
                (float)$item['quantity'] <= 0
            ) {
                return false;
            }
			if (
    			array_key_exists('unit', $item) &&
    			(
      		  		!is_string($item['unit']) ||
        			!in_array(
            			$item['unit'],
            			['db', 'l', 'kg'],
            			true
       	 				)
    			)
			) {
    			return false;
			}

            if (
                !isset($item['unit_price']) ||
                !is_numeric($item['unit_price']) ||
                (float)$item['unit_price'] < 0
            ) {
                return false;
            }


            if (
                !isset($item['total_price']) ||
                !is_numeric($item['total_price']) ||
                (float)$item['total_price'] < 0
            ) {
                return false;
            }
        }
    }


    return true;
}


/*
 * Szervizkönyv betöltése
 *
 * FONTOS:
 *
 * - nem létező fájl = normális, üres szervizkönyv
 * - üres fájl = hiba
 * - hibás JSON = hiba
 * - hibás struktúra = hiba
 *
 * Hibás adat esetén NEM adunk vissza üres tömböt.
 */
function loadServiceData(
    string $userId,
    int $carId
): array {

    $file = getServiceFile(
        $userId,
        $carId
    );


    /*
     * Még nincs szervizkönyv.
     *
     * Ez teljesen normális állapot.
     */
    if (!file_exists($file)) {

        return [
            'success' => true,
            'data' => getEmptyServiceData($carId),
            'error' => null
        ];
    }


    /*
     * Fájl olvasása
     */
    $json = file_get_contents($file);

    if ($json === false) {

        return [
            'success' => false,
            'data' => null,
            'error' => 'A szervizkönyv fájlja nem olvasható.'
        ];
    }


    /*
     * Üres fájl nem tekinthető üres szervizkönyvnek.
     */
    if (trim($json) === '') {

        return [
            'success' => false,
            'data' => null,
            'error' => 'A szervizkönyv fájlja üres vagy sérült.'
        ];
    }


    /*
     * JSON dekódolás
     */
    $data = json_decode(
        $json,
        true
    );


    /*
     * Hibás JSON
     */
    if (
        !is_array($data) ||
        json_last_error() !== JSON_ERROR_NONE
    ) {

        return [
            'success' => false,
            'data' => null,
            'error' => 'A szervizkönyv adatai sérültek.'
        ];
    }


    /*
     * Struktúra ellenőrzése
     */
    if (
        !validateServiceData(
            $data,
            $carId
        )
    ) {

        return [
            'success' => false,
            'data' => null,
            'error' => 'A szervizkönyv adatszerkezete érvénytelen.'
        ];
    }


    /*
     * Minden rendben.
     */
    return [
        'success' => true,
        'data' => $data,
        'error' => null
    ];
}


/*
 * Szervizkönyv mentése
 *
 * Csak érvényes struktúra menthető.
 */
function saveServiceData(
    string $userId,
    int $carId,
    array $data
): bool {

    /*
     * Adatstruktúra ellenőrzése
     */
    if (
        !validateServiceData(
            $data,
            $carId
        )
    ) {
        return false;
    }


    /*
     * Könyvtár létrehozása
     */
    if (
        !ensureServiceDirectory(
            $userId
        )
    ) {
        return false;
    }


    /*
     * Fájl
     */
    $file = getServiceFile(
        $userId,
        $carId
    );


    /*
     * JSON készítése
     */
    $json = json_encode(
        $data,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    );


    /*
     * Mentés
     */
    return file_put_contents(
        $file,
        $json,
        LOCK_EX
    ) !== false;
}

/*
 * Szervizkönyv és készlet együttes mentése.
 *
 * Mindkét adatállományt a memóriában módosítjuk,
 * majd külön ideiglenes fájlokba mentjük.
 * Az eredeti fájlok csak a sikeres előkészítés után cserélődnek.
 */
function saveServiceDataWithStock(
    string $userId,
    int $carId,
    array $serviceData,
    array $deductions
): array {

    if (
        (int)$userId <= 0 ||
        $carId <= 0 ||
        !validateServiceData($serviceData, $carId)
    ) {
        return [
            'success' => false,
            'error' => 'Érvénytelen szervizadatok.'
        ];
    }

    $partsDir = $_SERVER['DOCUMENT_ROOT']
        . '/data/parts/'
        . (int)$userId;

    $partsFile = $partsDir . '/' . $carId . '.json';
    $lockFile = $partsFile . '.lock';

    $serviceFile = getServiceFile($userId, $carId);

    $lock = null;
    $serviceTemp = null;
    $partsTemp = null;

    try {

        /*
         * Szervizkönyv mappája
         */
        if (!ensureServiceDirectory($userId)) {
            throw new RuntimeException(
                'Nem sikerült létrehozni a szervizkönyv mappáját.'
            );
        }

        /*
         * Készlet módosítása csak akkor szükséges,
         * ha van levonandó alkatrész.
         */
        if (!empty($deductions)) {

            if (
                !is_dir($partsDir) &&
                !mkdir($partsDir, 0750, true) &&
                !is_dir($partsDir)
            ) {
                throw new RuntimeException(
                    'Nem sikerült létrehozni a készlet mappáját.'
                );
            }

            /*
             * Közös készletzárolás
             */
            $lock = fopen($lockFile, 'c');

            if ($lock === false || !flock($lock, LOCK_EX)) {
                throw new RuntimeException(
                    'Nem sikerült zárolni a készletet.'
                );
            }

            /*
             * Aktuális készlet beolvasása
             */
            if (!is_file($partsFile)) {
                throw new RuntimeException(
                    'A készletfájl nem található.'
                );
            }

            $partsJson = file_get_contents($partsFile);

            if (
                $partsJson === false ||
                trim($partsJson) === ''
            ) {
                throw new RuntimeException(
                    'A készletfájl nem olvasható vagy üres.'
                );
            }

            $parts = json_decode(
                $partsJson,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (!is_array($parts)) {
                throw new RuntimeException(
                    'A készletfájl tartalma hibás.'
                );
            }

/*
 * Az aktuálisan mentendő szervizbejegyzés.
 */
$newEntry = !empty($serviceData['entries'])
    ? $serviceData['entries'][count($serviceData['entries']) - 1]
    : null;

if (!is_array($newEntry) || !isset($newEntry['items'])) {
    throw new RuntimeException(
        'A szervizbejegyzés alkatrészadatai érvénytelenek.'
    );
}

            /*
             * Levonandó mennyiségek ellenőrzése
             */
             
             
            foreach ($deductions as $partId => $quantity) {

                if (
                    !ctype_digit((string)$partId) ||
                    (int)$partId <= 0 ||
                    !is_numeric($quantity) ||
                    !is_finite((float)$quantity) ||
                    (float)$quantity <= 0
                ) {
                    throw new RuntimeException(
                        'Érvénytelen készletlevonási adat.'
                    );
                }

                $found = false;

                foreach ($parts as $part) {

                    if (
                        !is_array($part) ||
                        !isset($part['id']) ||
                        (int)$part['id'] !== (int)$partId
                    ) {
                        continue;
                    }

                    $found = true;
                    
                    /*
 * A szervizbejegyzésben szereplő alkatrészadatok
 * összehasonlítása az aktuális készlettel.
 */
$matched = false;

foreach ($newEntry['items'] as $entryItem) {

    if (
        (int)($entryItem['stock_id'] ?? 0) !== (int)$partId
    ) {
        continue;
    }

    $matched = true;

    if (
        (string)($entryItem['part_number'] ?? '') !==
            (string)$part['part_number'] ||

        (string)($entryItem['name'] ?? '') !==
            (string)$part['name'] ||

        (string)($entryItem['unit'] ?? '') !==
            (string)$part['unit']
    ) {
        throw new RuntimeException(
            'A készletes alkatrész adatai időközben megváltoztak.'
        );
    }
}

if (!$matched) {
    throw new RuntimeException(
        'A szervizbejegyzésben szereplő alkatrész nem található.'
    );
}

                    if (
                        !isset($part['quantity']) ||
                        !is_numeric($part['quantity']) ||
                        !is_finite((float)$part['quantity']) ||
                        (float)$part['quantity']
                            < (float)$quantity - 0.0000001
                    ) {
                        throw new RuntimeException(
                            'Nincs elegendő készlet a kiválasztott alkatrészből.'
                        );
                    }

                    break;
                }

                if (!$found) {
                    throw new RuntimeException(
                        'A kiválasztott alkatrész már nem található a készletben.'
                    );
                }
            }

            /*
             * Készlet módosítása a memóriában
             */
            foreach ($parts as &$part) {

                if (
                    !is_array($part) ||
                    !isset($part['id'])
                ) {
                    continue;
                }

                $partId = (int)$part['id'];

                if (!isset($deductions[$partId])) {
                    continue;
                }

                $newQuantity =
                    (float)$part['quantity']
                    - (float)$deductions[$partId];

                $part['quantity'] =
                    abs($newQuantity) < 0.0000001
                        ? 0
                        : $newQuantity;
            }

            unset($part);

            /*
             * Módosított készlet JSON
             */
            $partsJson = json_encode(
                $parts,
                JSON_PRETTY_PRINT |
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES |
                JSON_THROW_ON_ERROR
            );
        }

        /*
         * Módosított szervizkönyv JSON
         */
        $serviceJson = json_encode(
            $serviceData,
            JSON_PRETTY_PRINT |
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_THROW_ON_ERROR
        );

        /*
         * Ideiglenes szervizfájl létrehozása
         */
        $serviceTemp = tempnam(
            dirname($serviceFile),
            'service_tmp_'
        );

        if ($serviceTemp === false) {
            throw new RuntimeException(
                'Nem sikerült létrehozni az ideiglenes szervizfájlt.'
            );
        }

        $written = file_put_contents(
            $serviceTemp,
            $serviceJson
        );

        if ($written !== strlen($serviceJson)) {
            throw new RuntimeException(
                'A szervizfájl ideiglenes mentése sikertelen.'
            );
        }

        /*
         * Szervizfájl jogosultságai
         */
        $serviceMode = is_file($serviceFile)
            ? (fileperms($serviceFile) & 0777)
            : 0640;

        if (!chmod($serviceTemp, $serviceMode)) {
            throw new RuntimeException(
                'Nem sikerült beállítani a szervizfájl jogosultságait.'
            );
        }

        /*
         * Ideiglenes készletfájl létrehozása
         */
        if (!empty($deductions)) {

            $partsTemp = tempnam(
                $partsDir,
                'parts_tmp_'
            );

            if ($partsTemp === false) {
                throw new RuntimeException(
                    'Nem sikerült létrehozni az ideiglenes készletfájlt.'
                );
            }

            $written = file_put_contents(
                $partsTemp,
                $partsJson
            );

            if ($written !== strlen($partsJson)) {
                throw new RuntimeException(
                    'A készlet ideiglenes mentése sikertelen.'
                );
            }

            $partsMode = fileperms($partsFile) & 0777;

            if (!chmod($partsTemp, $partsMode)) {
                throw new RuntimeException(
                    'Nem sikerült beállítani a készletfájl jogosultságait.'
                );
            }
        }

        /*
         * Mindkét ideiglenes fájl sikeresen elkészült.
         * Eredeti fájlok cseréje.
         */
        if (!empty($deductions)) {

            if (!rename($partsTemp, $partsFile)) {
                throw new RuntimeException(
                    'A készletfájl véglegesítése sikertelen.'
                );
            }

            $partsTemp = null;
        }

        if (!rename($serviceTemp, $serviceFile)) {
            throw new RuntimeException(
                'A szervizfájl véglegesítése sikertelen.'
            );
        }

        $serviceTemp = null;

        return [
            'success' => true,
            'error' => ''
        ];

    } catch (Throwable $e) {

        return [
            'success' => false,
            'error' => $e->getMessage()
        ];

    } finally {

        /*
         * Megmaradt ideiglenes fájlok törlése
         */
        if ($serviceTemp !== null && is_file($serviceTemp)) {
            unlink($serviceTemp);
        }

        if ($partsTemp !== null && is_file($partsTemp)) {
            unlink($partsTemp);
        }

        /*
         * Készletzárolás feloldása
         */
        if (is_resource($lock)) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/*
 * Következő szervizbejegyzés ID
 */
function getNextServiceEntryId(
    array $entries
): int {

    $nextId = 1;

    foreach ($entries as $entry) {

        if (
            isset($entry['id']) &&
            is_numeric($entry['id'])
        ) {

            $nextId = max(
                $nextId,
                (int)$entry['id'] + 1
            );
        }
    }

    return $nextId;
}

/*
 * Új szervizbejegyzés dátum- és kilométeróra-állásának ellenőrzése
 *
 * A szervizkönyvben időben és kilométerben csak előre haladhatunk.
 *
 * A függvény nem feltételezi, hogy az entries tömb sorrendben van.
 * Mindig megkeresi a legutóbbi dátumú érvényes bejegyzést.
 */
function validateServiceEntryOrder(
    array $entries,
    string $date,
    ?int $km
): array {

    if (empty($entries)) {
        return [
            'success' => true,
            'error' => ''
        ];
    }


    /*
     * Legutóbbi bejegyzés keresése dátum alapján
     */
    $lastEntry = null;
    $lastDate = null;

    foreach ($entries as $entry) {

        if (!is_array($entry)) {
            continue;
        }

        $entryDate = trim(
            (string)($entry['date'] ?? '')
        );

        if ($entryDate === '') {
            continue;
        }

        if (
            $lastDate === null ||
            $entryDate > $lastDate
        ) {
            $lastDate = $entryDate;
            $lastEntry = $entry;
        }
    }


    /*
     * Ha nincs értelmezhető korábbi dátum,
     * nincs mihez viszonyítani.
     */
    if ($lastEntry === null) {
        return [
            'success' => true,
            'error' => ''
        ];
    }


    /*
     * Dátum ellenőrzése
     */
    if ($date < $lastDate) {

        return [
            'success' => false,
            'error' =>
                'A szervizbejegyzés dátuma nem lehet korábbi az előző bejegyzés dátumánál.'
        ];
    }


    /*
     * Kilométeróra-állás ellenőrzése
     *
     * Csak akkor hasonlítjuk össze,
     * ha az új és az előző bejegyzésnél is van km.
     */
    if (
        $km !== null &&
        isset($lastEntry['km']) &&
        $lastEntry['km'] !== '' &&
        is_numeric($lastEntry['km'])
    ) {

        $lastKm = (int)$lastEntry['km'];

        if ($km < $lastKm) {

            return [
                'success' => false,
                'error' =>
                    'A kilométeróra-állás nem lehet kisebb az előző szervizbejegyzés értékénél.'
            ];
        }
    }


    /*
     * Minden ellenőrzés sikeres
     */
    return [
        'success' => true,
        'error' => ''
    ];
}

/*
 * CSRF token
 */
function getServiceCsrfToken(): string
{
    if (
        empty(
            $_SESSION['service_csrf_token']
        )
    ) {

        $_SESSION['service_csrf_token'] =
            bin2hex(
                random_bytes(32)
            );
    }

    return $_SESSION[
        'service_csrf_token'
    ];
}


/*
 * CSRF ellenőrzése
 */
function verifyServiceCsrf(): bool
{
    if (
        !isset($_POST['csrf_token']) ||
        !isset(
            $_SESSION['service_csrf_token']
        )
    ) {
        return false;
    }

    return hash_equals(
        $_SESSION['service_csrf_token'],
        $_POST['csrf_token']
    );
}


/*
 * Szervizkönyv biztonságos kontextus lekérése
 *
 * Ellenőrzi:
 *
 * - be van-e jelentkezve
 * - érvényes-e az autó ID
 * - az autó valóban a felhasználóhoz tartozik
 */
function getServiceContext(
    int $carId,
    ?int $targetUserId = null
): array {

    $userId = requireLogin();
    
    if ($targetUserId !== null) {
    $userId = (string)$targetUserId;
}


    if ($carId <= 0) {
        denyAccess();
    }


    $car = requireServiceCar(
        $carId,
    $targetUserId
    );


    return [
        'user_id' => $userId,
        'car_id' => $carId,
        'car' => $car
    ];
}
