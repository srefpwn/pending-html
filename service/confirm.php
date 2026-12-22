<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/init.php';
require_once __DIR__ . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/parts/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/navigation.php';

/*
 * Bejelentkezés ellenőrzése
 */
$userId = requireLogin();

/*
 * Adminból megnyitott másik felhasználó kezelése
 */
$targetUserId = filter_input(
    INPUT_GET,
    'user_id',
    FILTER_VALIDATE_INT
);

if (
    $targetUserId !== false &&
    $targetUserId !== null
) {

    if (!isAdmin()) {
        denyAccess();
    }

    require_once $_SERVER['DOCUMENT_ROOT'] . '/users/functions.php';

    $targetUser = getUserById($targetUserId);

    if ($targetUser === null) {
        denyAccess();
    }

    $userId = $targetUserId;
}

/*
 * Autó ID
 */
$carId = filter_input(
    INPUT_GET,
    'car',
    FILTER_VALIDATE_INT
);


/*
 * Érvényes autó ID
 */
if (
    $carId === false ||
    $carId === null ||
    $carId <= 0
) {
    denyAccess();
}


/*
 * Saját autó ellenőrzése
 */
$car = requireServiceCar(
    $carId,
    $targetUserId !== false && $targetUserId !== null
        ? (int)$targetUserId
        : null
);

/*
 * Függőben lévő bejegyzés ellenőrzése
 *
 * Az add.php ezt a sessionbe menti:
 *
 * service_pending_entry
 * ├── user_id
 * ├── car_id
 * └── entry
 */
$pendingEntry =
    $_SESSION['service_pending_entries'][(string)$userId][(string)$carId]
    ?? null;

if (!is_array($pendingEntry)) {

    header(
        'Location: /service/add.php?car='
        . (int)$carId
    );

    exit;
}


/*
 * Függőben lévő adatok
 */
$pending = $pendingEntry;


/*
 * Felhasználó ellenőrzése
 *
 * A sessionben lévő bejegyzés csak annak
 * a felhasználónak használható fel,
 * aki létrehozta.
 */
if (
    !isset($pending['user_id']) ||
    (string)$pending['user_id'] !== (string)$userId
) {

    unset(
    $_SESSION['service_pending_entries'][(string)$userId][(string)$carId]
);

if (
    empty($_SESSION['service_pending_entries'][(string)$userId])
) {
    unset(
        $_SESSION['service_pending_entries'][(string)$userId]
    );
}

    denyAccess();
}


/*
 * Autó ID ellenőrzése
 */
if (
    !isset($pending['car_id']) ||
    (int)$pending['car_id'] !== $carId
) {

   unset(
    $_SESSION['service_pending_entries'][(string)$userId][(string)$carId]
);

if (
    empty($_SESSION['service_pending_entries'][(string)$userId])
) {
    unset(
        $_SESSION['service_pending_entries'][(string)$userId]
    );
}

    denyAccess();
}


/*
 * Bejegyzés ellenőrzése
 */
if (
    !isset($pending['entry']) ||
    !is_array($pending['entry'])
) {

unset(
    $_SESSION['service_pending_entries'][(string)$userId][(string)$carId]
);

if (
    empty($_SESSION['service_pending_entries'][(string)$userId])
) {
    unset(
        $_SESSION['service_pending_entries'][(string)$userId]
    );
}

    denyAccess();
}


/*
 * A tényleges függőben lévő bejegyzés
 */
$entryData =
    $pending['entry'];



/*
 * CSRF token
 */
$csrfToken =
    getServiceCsrfToken();


/*
 * Üzenet
 */
$message = '';
$messageType = '';


/*
 * Véglegesítés
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /*
     * CSRF ellenőrzés
     */
    if (!verifyServiceCsrf()) {

        $message =
            'Érvénytelen kérés.';

        $messageType = 'error';

    /*
     * Művelet ellenőrzése
     */
    } elseif (
        !isset($_POST['action']) ||
        $_POST['action'] !== 'confirm'
    ) {

        $message =
            'Érvénytelen művelet.';

        $messageType = 'error';

    } else {

/*
 * Készletes alkatrészek ellenőrzése.
 *
 * A készletet itt még nem módosítjuk.
 */
$stockValidation = [
    'success' => true,
    'error' => ''
];

try {

    $stockParts = loadCarParts(
        $userId,
        $carId
    );

    $stockPartsById = [];

    foreach ($stockParts as $part) {
        $stockPartsById[(int)$part['id']] = $part;
    }

    $stockUsage = [];

    foreach (
        ($entryData['items'] ?? []) as $item
    ) {

        $stockId = (int)(
            $item['stock_id'] ?? 0
        );

        // Kézzel felvitt alkatrész.
        if ($stockId <= 0) {
            continue;
        }

        // Készletből csak Szerviz kategóriánál használható.
        if (($entryData['title'] ?? '') !== 'Szerviz') {
            $stockValidation = [
                'success' => false,
                'error' => 'Készletes alkatrész csak Szerviz kategóriában használható.'
            ];
            break;
        }

        // Ellenőrizzük, hogy az alkatrész még létezik-e.
        if (!isset($stockPartsById[$stockId])) {
            $stockValidation = [
                'success' => false,
                'error' => 'A kiválasztott alkatrész már nem található a készletben.'
            ];
            break;
        }

        $stockPart = $stockPartsById[$stockId];

        $quantity = $item['quantity'] ?? null;

        if (
            !is_numeric($quantity) ||
            (float)$quantity <= 0
        ) {
            $stockValidation = [
                'success' => false,
                'error' => 'A készletes alkatrész mennyisége érvénytelen.'
            ];
            break;
        }

        // Az alkatrész adatait is összevetjük a készlettel.
        if (
            (string)($item['part_number'] ?? '') !==
                $stockPart['part_number'] ||
            (string)($item['name'] ?? '') !==
                $stockPart['name'] ||
            (string)($item['unit'] ?? '') !==
                $stockPart['unit']
        ) {
            $stockValidation = [
                'success' => false,
                'error' => 'A készletes alkatrész adatai időközben megváltoztak.'
            ];
            break;
        }

        // Az azonos alkatrészhez tartozó mennyiségeket összeadjuk.
        $stockUsage[$stockId] =
            ($stockUsage[$stockId] ?? 0) +
            (float)$quantity;
    }

    // Összesített készletmennyiség ellenőrzése.
    if ($stockValidation['success']) {

        foreach ($stockUsage as $stockId => $usedQuantity) {

            $availableQuantity =
                (float)$stockPartsById[$stockId]['quantity'];

            if (
                !is_finite($availableQuantity) ||
                $availableQuantity < 0 ||
                $usedQuantity >
                    $availableQuantity + 0.0000001
            ) {
                $stockValidation = [
                    'success' => false,
                    'error' => 'A kiválasztott alkatrészből már nincs elegendő készlet.'
                ];
                break;
            }
        }
    }

} catch (Throwable $e) {

    $stockValidation = [
        'success' => false,
        'error' => 'A készlet ellenőrzése sikertelen. Kérjük, próbálja újra.'
    ];
}
        /*
         * A szervizkönyv aktuális
         * állapotának betöltése.
         *
         * FONTOS:
         *
         * Ha a JSON hibás vagy sérült,
         * nem kezeljük üres szervizkönyvként.
         */
        $serviceResult =
            loadServiceData(
                $userId,
                $carId
            );


        /*
         * Betöltési hiba
         */
        if (!$stockValidation['success']) {

    $message = $stockValidation['error'];
    $messageType = 'error';

} elseif (
    !$serviceResult['success']
) {

            $message =
                $serviceResult['error']
                ?? 'A szervizkönyv nem tölthető be.';

            $messageType = 'error';

        } else {

            /*
             * Aktuális szervizkönyv
             */
            $serviceData =
                $serviceResult['data'];


            /*
             * Bejegyzés dátuma
             */
            $entryDate =
                trim(
                    (string)(
                        $entryData['date'] ?? ''
                    )
                );


            /*
             * Bejegyzés kilométeróra-állása
             */
            $entryKm = null;

            if (
                isset($entryData['km']) &&
                $entryData['km'] !== ''
            ) {

                $entryKm =
                    (int)$entryData['km'];
            }


            /*
             * Dátum- és kilométer-sorrend
             * ismételt ellenőrzése.
             *
             * Erre azért van szükség,
             * mert az add.php és a confirm.php
             * között az aktuális JSON változhatott.
             */
            $orderValidation =
                validateServiceEntryOrder(
                    $serviceData['entries'],
                    $entryDate,
                    $entryKm
                );


            /*
             * Sorrendi hiba
             */
            if (
                !$orderValidation['success']
            ) {

                $message =
                    $orderValidation['error'];

                $messageType = 'error';

            } else {

                /*
                 * Új ID generálása.
                 *
                 * Az ID-t nem a sessionből
                 * és nem a böngészőtől vesszük.
                 */
                $entryData['id'] =
                    getNextServiceEntryId(
                        $serviceData['entries']
                    );


                /*
                 * Bejegyzés hozzáadása
                 */
                $serviceData['entries'][] =
                    $entryData;



/*
 * Szervizkönyv és készlet együttes mentése.
 */
$saveResult = saveServiceDataWithStock(
    (string)$userId,
    $carId,
    $serviceData,
    $stockUsage
);

if ($saveResult['success']) {

    /*
     * Sikeres mentés után
     * a pending adat törölhető.
     */
unset(
    $_SESSION['service_pending_entries'][(string)$userId][(string)$carId]
);

if (
    empty($_SESSION['service_pending_entries'][(string)$userId])
) {
    unset(
        $_SESSION['service_pending_entries'][(string)$userId]
    );
}

    /*
     * Vissza a szervizkönyvhöz
     */
    header(
        'Location: /service/?'
        . (
            $targetUserId !== false &&
            $targetUserId !== null
                ? 'user_id=' . (int)$targetUserId . '&car=' . (int)$carId
                : 'car=' . (int)$carId
        )
    );
    exit;

} else {

    $message =
        $saveResult['error']
        ?? 'A szervizbejegyzés mentése sikertelen.';

    $messageType = 'error';
}

            }
        }
    }
}


/*
 * Autó adatai
 */
$carName = trim(
    (string)(
        $car['name'] ?? ''
    )
);

$vin = (string)(
    $car['vin'] ?? ''
);


/*
 * Bejegyzés adatai
 */
$date = (string)(
    $entryData['date'] ?? ''
);

$km = (string)(
    $entryData['km'] ?? ''
);

$type = (string)(
    $entryData['type'] ?? 'simple'
);

$title = (string)(
    $entryData['title'] ?? ''
);

$description = (string)(
    $entryData['description'] ?? ''
);

$totalCost =
    $entryData['total_cost'] ?? 0;

$laborCost =
    $entryData['labor_cost'] ?? 0;


/*
 * Alkatrészek
 */
$items = (
    isset($entryData['items']) &&
    is_array($entryData['items'])
)
    ? $entryData['items']
    : [];


/*
 * Költség formázása
 */
function formatServicePrice(
    $value
): string {

    if (!is_numeric($value)) {
        return '0 Ft';
    }

    return number_format(
        (float)$value,
        0,
        ',',
        ' '
    ) . ' Ft';
}

?>

<html>
<head>
    <title>RichCars - Új bejegyzés - Szervizkönyv</title>
		<meta charset="UTF-8">
		<link rel="icon" href="/favicon.ico" type="image/x-icon" />
		<link rel="shortcut icon" href="/favicon.ico" type="image/x-icon" />
    	<link href="/css.css" rel="stylesheet" type="text/css" />
		<script type="text/javascript" src="/scripts/jquery.min.js"></script>
		<script type="text/javascript" src="/scripts/jquery.timers-1.1.2.js"></script>
</head>
<body>
<table class="table-100-center site-bg">
    <tr>
        <td>
            <?php require_once $_SERVER['DOCUMENT_ROOT'] . '/menu.php'; ?>
            <table class="table-100-center">
                <tr>
                    <td class="submenu textv-top">
                        <table width="100%" style="width:100%;" align="left">
                            <tr>
                                <td class="textv-top">
                                <a href="/service/add.php?car=<?= (int)$carId ?>" class="leftmenu-back">Vissza</a>
								</td>
							</tr>
                        </table>
                    </td>
                </tr>
 				<tr>
                    <td align="left">
                        <table style="width:100%;">
                            <tr>
                                <td>
                                    <table align="left" width="100%" class="table-border">
                                        <tr>
                                            <td class="textv-top">
                                                <table align="center" class="table-border" width="100%">
                                                    <!-- Cím -->
                                                    <tr>
                                                        <td style="padding:0px;text-align:center;">
                                                        <span class="epc-title"><?php if ($carName !== ''): ?><?= htmlspecialchars($carName) ?><?php endif; ?> - <?= htmlspecialchars($vin) ?> - Szervizbejegyzés ellenőrzése</span>
														</td>
													</tr>
													 <tr>
                                                        <td style="padding:20px;text-align:center;">
                                                            <span style="color:red;font-size:14px;">Figyelem!<br><br>Kérjük, ellenőrizze a bejegyzés minden adatát. A végleges mentés után a bejegyzés nem módosítható és nem törölhető.</span>
                                                        </td>
                                                    </tr>
													<!-- Üzenet -->
                                                    <?php if ($message !== ''): ?>
                                                    <tr>
                                                        <td style="padding:20px;text-align:center;">
                                                    	<span style="color:red;"><?= htmlspecialchars($message) ?></span>
                                                        </td>
                                                    </tr>
                                                    <?php endif; ?>
                                                    <tr>
														<td style=" padding:20px; text-align:center;">
														<!-- Alapadatok -->
														<table align="center" class="table-border" width="100%">
															<tr>
																<td class="pl10 epc-text row-odd p10 text-left" style="background-color:#bb271a;color:#ffffff;width:100%;text-align:center;">Adatok
																</td>
															</tr>
														</table>
														<table align="center" style="text-align:left;border-spacing:0px;padding-bottom:20px;" width="100%" class="table-border">
															<!-- Dátum -->
															<tr>
																<td width="200" class="epc-text row-even p5 pl10">Dátum:
																</td>
																<td width="200" class="epc-text row-even p5 pr10 text-right"><?= htmlspecialchars($date) ?>
																</td>
															</tr>
															<!-- Kilométer -->
															<tr>
																<td class="pr5 epc-text row-odd p5 pl10">Kilométer:
																</td>
																<td class="epc-text row-odd p5 pr10 text-right"><?php if ($km !== ''): ?><?= number_format( (int)$km, 0, ',', ' ') ?> km<?php else: ?>Nincs megadva<?php endif; ?>
																</td>
															</tr>
															<!-- Megnevezés -->
															<tr>
																<td class="pr5 epc-text row-even p5 pl10">Kategória:
																</td>
																<td class="epc-text row-even p5 pr10 text-right"><?= htmlspecialchars($title) ?>
																</td>
															</tr>
															<!-- Megjegyzés -->
															<tr>
																<td class="pr5 epc-text row-odd p5 pl10">Megjegyzés:
																</td>
																<td class="epc-text row-odd p5 pr10 text-right"><?php if ($description !== ''): ?><?= nl2br( htmlspecialchars($description)) ?><?php endif; ?>
																</td>
															</tr>
														<!-- Egyszerű költség -->
														<?php if ($type === 'simple'): ?>
															<tr>
																<td width="200" class="pr5 epc-text row-odd p5 pl10" style="background-color:#444444;color:#ffffff;">Szerviz költsége:
																</td>
																<td width="200" class="epc-text row-odd p5 pr10 text-right" style="background-color:#444444;color:#ffffff;"><?= formatServicePrice($totalCost) ?>
																</td>
															</tr>
														<?php endif; ?>
														</table>
														<?php if ($type === 'detailed'): ?>
														<!-- Alkatrészek -->
														<table align="center" style="width:100%;text-align:center;" class="table-border servicestable2">											
															<tr>
																<td class="pl10 epc-text row-odd p10 text-left" style="background-color:#bb271a;color:#ffffff; width:15%;">Cikkszám
																</td>
																<td class="pl10 epc-text row-odd p10 text-left" style="background-color:#bb271a;color:#ffffff;">Megnevezés
																</td>
																<td class="pr10 epc-text row-odd p10 text-right" style="background-color:#bb271a;color:#ffffff;">Egységár
																</td>
																<td class="pr5 epc-text row-odd p10" style="background-color:#bb271a;color:#ffffff; width:15%;">Mennyiség
																</td>
																<td class="pr10 epc-text row-odd p10 text-right" style="background-color:#bb271a;color:#ffffff; width:8%;">Összesen
																</td>
															</tr>
<?php foreach ($items as $index => $item): ?>
<?php

$rowClass =
    ($index % 2 === 0)
        ? 'row-even'
        : 'row-odd';

$partNumber =
    (string)(
        $item['part_number'] ?? ''
    );

$itemName =
    (string)(
        $item['name'] ?? ''
    );

$unitPrice =
    (float)(
        $item['unit_price'] ?? 0
    );

$quantity =
    (float)(
        $item['quantity'] ?? 0
    );
    
    
$itemUnit =
    (string)(
        $item['unit'] ?? 'db'
    );

$itemTotal =
    isset($item['total_price']) &&
    is_numeric($item['total_price'])
        ? (float)$item['total_price']
        : $quantity * $unitPrice;
        $itemTotal = $quantity * $unitPrice;

?>
															<tr>
																<td class="pl10 epc-text <?= $rowClass ?> p5 text-left"><?= htmlspecialchars($partNumber) ?>
																</td>
																<td class="pl10 epc-text <?= $rowClass ?> p5 text-left"><?= htmlspecialchars($itemName) ?>
																</td>
																<td class="pr10 epc-text <?= $rowClass ?> p5 text-right"><?= formatServicePrice($unitPrice) ?>
																</td>
																<td class="pr5 epc-text <?= $rowClass ?> p5"><?= htmlspecialchars((string)$quantity . ' ' . ($itemUnit === 'l' ? 'L' : $itemUnit), ENT_QUOTES, 'UTF-8') ?>
																</td>
																<td class="pr10 epc-text <?= $rowClass ?> p5 text-right"><?= formatServicePrice($itemTotal) ?>
																</td>
															</tr>
														<?php endforeach; ?>
														</table>
														<?php if (empty($items)): ?>
														<table align="center" class="table-border">
															<tr>
																<td style="background-color:#bb271a;color:#ffffff;width:400px;text-align:center;" class="p10">Nincs rögzített alkatrész.
																</td>
															</tr>
														</table>
														<?php endif; ?>
														<!-- Munkadíj -->
														<table align="center" style="width:100%;text-align:center;" class="table-border servicestable2">	
															<tr>
																<td class="pr5 epc-text row-odd p5 text-left" style="padding-left:10px;background-color:#aaaaaa;">Munkadíj
																</td>
																<td width="300" class="epc-text row-odd p5 text-right" style="padding-right:10px;background-color:#aaaaaa;"><?= formatServicePrice($laborCost) ?>
																</td>
															</tr>
															<!-- Teljes költség -->
															<tr>
																<td class="pr5 epc-text row-odd p5 text-left" style="padding-left:10px;background-color:#444444;color:#ffffff;">Teljes költség
																</td>
																<td width="300" class="epc-text row-odd p5 text-right" style="padding-right:10px;background-color:#444444;color:#ffffff;"><?= formatServicePrice($totalCost) ?>
																</td>
															</tr>
														</table>
														<?php endif; ?>
														<!-- Véglegesítés -->
														<form method="post">
														<input type="hidden" name="action" value="confirm">
														<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
														<table align="center" class="table-border">
															<tr>
																<td style="width:250px;text-align:center;" class="p20"><button type="submit">Az adatok helyesek – véglegesítés</button>
																</td>
															</tr>
														</table>
														</form>
														</td>
													</tr>
												</table>
												</td>
											</tr>
										</table>
										</td>
									</tr>
								</table>
								</td>
							</tr>
						</table>
						</td>
					</tr>
				</table>
				</td>
			</tr>
		</table>
		<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/bottom.php'; ?>
		</td>
	</tr>
</table>
</body>
</html>
