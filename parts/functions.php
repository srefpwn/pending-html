<?php

if (!defined('APP_INIT')) {
    http_response_code(403);
    exit;
}
/**
 * Az alkatrészek kategóriáinak közös sorrendje.
 */
function getPartCategories(): array
{
    return [
        'Folyadékok',
        'Szűrők',
        'Fék',
        'Futómű',
        'Motor',
        'Csavarok, alátétek',
        'Patentek',
        'Egyéb'
    ];
}

/**
 * Alkatrészlista módosítása közös zárolással és biztonságos mentéssel.
 *
 * A módosító callback referenciaként kapja meg az alkatrészek tömbjét.
 * Csak sikeres callback esetén történik mentés.
 */
function modifyCarParts(
    int $userId,
    int $carId,
    callable $modifier
): array {
    if ($userId <= 0 || $carId <= 0) {
        return [
            'success' => false,
            'error' => 'Érvénytelen felhasználó- vagy autóazonosító.'
        ];
    }

    $partsDir = $_SERVER['DOCUMENT_ROOT']
        . '/data/parts/'
        . $userId;

    if (
        !is_dir($partsDir) &&
        !mkdir($partsDir, 0750, true) &&
        !is_dir($partsDir)
    ) {
        return [
            'success' => false,
            'error' => 'Nem sikerült létrehozni az alkatrészek mappáját.'
        ];
    }

    $partsFile = $partsDir . '/' . $carId . '.json';
    $lockFile = $partsFile . '.lock';

    $lock = @fopen($lockFile, 'c');

    if ($lock === false) {
        return [
            'success' => false,
            'error' => 'Nem sikerült megnyitni a készlet zárolófájlját.'
        ];
    }

    $tempFile = null;

    if (!flock($lock, LOCK_EX)) {
        fclose($lock);

        return [
            'success' => false,
            'error' => 'Nem sikerült zárolni az alkatrészlistát.'
        ];
    }

    try {
        $parts = [];

        if (is_file($partsFile)) {
            $contents = file_get_contents($partsFile);

            if ($contents === false) {
                throw new RuntimeException(
                    'Nem sikerült beolvasni az alkatrészfájlt.'
                );
            }

            if (trim($contents) === '') {
    throw new RuntimeException(
        'Az alkatrészfájl üres.'
    );
}

$decoded = json_decode($contents, true);

if (
    json_last_error() !== JSON_ERROR_NONE ||
    !is_array($decoded)
) {
    throw new RuntimeException(
        'Az alkatrészfájl tartalma hibás.'
    );
}

$parts = $decoded;
        }

        $result = $modifier($parts);

        if (
            !is_array($result) ||
            empty($result['success'])
        ) {
            return is_array($result)
                ? $result
                : [
                    'success' => false,
                    'error' => 'A készletmódosítás sikertelen.'
                ];
        }

        $json = json_encode(
            $parts,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        );

        if ($json === false) {
            throw new RuntimeException(
                'Nem sikerült előkészíteni a készlet mentését.'
            );
        }

$fileMode = 0640;

if (is_file($partsFile)) {
    $existingMode = fileperms($partsFile);

    if ($existingMode === false) {
        throw new RuntimeException(
            'Nem sikerült lekérni a készletfájl jogosultságait.'
        );
    }

    $fileMode = $existingMode & 0777;
}

        $tempFile = tempnam($partsDir, 'parts_tmp_');

        if ($tempFile === false) {
            throw new RuntimeException(
                'Nem sikerült létrehozni az ideiglenes fájlt.'
            );
        }

        $written = file_put_contents($tempFile, $json, LOCK_EX);

        if ($written !== strlen($json)) {
            throw new RuntimeException(
                'Az ideiglenes készletfájl írása nem sikerült.'
            );
        }
        
        if (!chmod($tempFile, $fileMode)) {
    throw new RuntimeException(
        'Nem sikerült beállítani a készletfájl jogosultságait.'
    );
}

        if (!rename($tempFile, $partsFile)) {
            throw new RuntimeException(
                'A készletfájl véglegesítése nem sikerült.'
            );
        }

        $tempFile = null;

        return $result;

    } catch (Throwable $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];

    } finally {
        if ($tempFile !== null && is_file($tempFile)) {
            unlink($tempFile);
        }

        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * Egy autó alkatrészlistájának betöltése.
 *
 * Hiányzó fájl esetén üres listát ad vissza.
 * Hibás JSON esetén kivételt dob.
 */
function loadCarParts(int $userId, int $carId): array
{
    $partsFile = $_SERVER['DOCUMENT_ROOT']
        . '/data/parts/'
        . $userId
        . '/'
        . $carId
        . '.json';

    if (!file_exists($partsFile)) {
        return [];
    }

    if (!is_file($partsFile) || !is_readable($partsFile)) {
        throw new RuntimeException(
            'Az alkatrészlista fájlja nem olvasható.'
        );
    }

    $json = file_get_contents($partsFile);

    if ($json === false) {
        throw new RuntimeException(
            'Az alkatrészlista betöltése sikertelen.'
        );
    }

    $data = json_decode($json);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        throw new RuntimeException(
            'Az alkatrészlista JSON-fájlja hibás.'
        );
    }

    $parts = [];

    foreach ($data as $part) {
        if (
            !is_object($part) ||
            !isset(
                $part->id,
                $part->part_number,
                $part->name,
                $part->quantity
            ) ||
            !is_numeric($part->id) ||
            !is_numeric($part->quantity)
        ) {
            throw new RuntimeException(
                'Az alkatrészlista egyik tétele hibás.'
            );
        }

        $parts[] = [
    'id' => (int)$part->id,
    'part_number' => (string)$part->part_number,
    'name' => (string)$part->name,
    'category' => (string)($part->category ?? ''),
    'unit' => (string)$part->unit,
    'quantity' => (float)$part->quantity
];
    }

    return $parts;
}

/**
 * Alkatrészek mennyiségének levonása a készletből.
 *
 * A $deductions tömb formátuma:
 * [
 *     12 => 2,
 *     15 => 0.5
 * ]
 *
 * A kulcs az alkatrész ID-ja, az érték a levonandó mennyiség.
 *
 * A készletfájl zárolása alatt történik az ellenőrzés és a mentés.
 */
/**
 * Alkatrészek mennyiségének levonása a készletből.
 *
 * A $deductions tömb formátuma:
 * [
 *     12 => 2,
 *     15 => 0.5
 * ]
 */
function deductCarPartStock(
    int $userId,
    int $carId,
    array $deductions
): array {
    if ($userId <= 0 || $carId <= 0 || empty($deductions)) {
        return [
            'success' => false,
            'error' => 'Érvénytelen készletmódosítási adatok.'
        ];
    }

    $normalizedDeductions = [];

    foreach ($deductions as $partId => $quantity) {
        if (
            !ctype_digit((string)$partId) ||
            (int)$partId <= 0 ||
            !is_numeric($quantity) ||
            !is_finite((float)$quantity) ||
            (float)$quantity <= 0
        ) {
            return [
                'success' => false,
                'error' => 'Érvénytelen alkatrészazonosító vagy mennyiség.'
            ];
        }

        $id = (int)$partId;

        $normalizedDeductions[$id] =
            ($normalizedDeductions[$id] ?? 0)
            + (float)$quantity;

        if (!is_finite($normalizedDeductions[$id])) {
            return [
                'success' => false,
                'error' => 'Érvénytelen levonandó mennyiség.'
            ];
        }
    }

    return modifyCarParts(
        $userId,
        $carId,
        function (&$parts) use ($normalizedDeductions): array {

            // Először minden tételt ellenőrzünk.
            foreach ($normalizedDeductions as $partId => $quantity) {
                $found = false;

                foreach ($parts as $part) {
                    if (
                        !is_array($part) ||
                        !isset($part['id']) ||
                        (int)$part['id'] !== $partId
                    ) {
                        continue;
                    }

                    $found = true;

                    if (
                        !isset($part['quantity']) ||
                        !is_numeric($part['quantity']) ||
                        !is_finite((float)$part['quantity']) ||
                        (float)$part['quantity'] < $quantity - 0.0000001
                    ) {
                        return [
                            'success' => false,
                            'error' => 'Nincs elegendő készlet a kiválasztott alkatrészből.'
                        ];
                    }

                    break;
                }

                if (!$found) {
                    return [
                        'success' => false,
                        'error' => 'A kiválasztott alkatrész már nem található a készletben.'
                    ];
                }
            }

            // Csak az összes ellenőrzés sikere után vonunk le.
            foreach ($parts as &$part) {
                if (!is_array($part) || !isset($part['id'])) {
                    continue;
                }

                $partId = (int)$part['id'];

                if (!isset($normalizedDeductions[$partId])) {
                    continue;
                }

                $newQuantity =
                    (float)$part['quantity']
                    - $normalizedDeductions[$partId];

                $part['quantity'] = abs($newQuantity) < 0.0000001
                    ? 0
                    : $newQuantity;
            }

            unset($part);

            return [
                'success' => true,
                'error' => ''
            ];
        }
    );
}
