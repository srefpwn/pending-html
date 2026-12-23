<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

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
 *
 * GET:
 * /service/add.php?car=1
 */
$carId = filter_input(
    INPUT_GET,
    'car',
    FILTER_VALIDATE_INT
);


/*
 * POST esetén a car ID POST-ból is érkezhet
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postCarId = filter_input(
        INPUT_POST,
        'car_id',
        FILTER_VALIDATE_INT
    );

    if (
        $postCarId !== false &&
        $postCarId !== null
    ) {
        $carId = $postCarId;
    }
}


/*
 * Érvényes autó ID ellenőrzése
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
        ? $targetUserId
        : null
);
/*
 * Autó adatai a megjelenítéshez
 */
$carName = trim(
    (string)($car['name'] ?? '')
);

$vin = (string)(
    $car['vin'] ?? ''
);

/*
 * Az autó alkatrészkészletének betöltése
 */
$carParts = loadCarParts($userId, $carId);

/*
 * Készletelemek indexelése ID alapján
 */

$carPartsById = [];

foreach ($carParts as $part) {
    if (isset($part['id'])) {
        $carPartsById[(int)$part['id']] = $part;
    }
}

/*
 * Csak a pozitív készletmennyiségű
 * alkatrészek megjelenítéséhez
 */
$availableCarParts = [];

foreach ($carParts as $part) {
    if (
        isset($part['quantity']) &&
        is_numeric($part['quantity']) &&
        (float)$part['quantity'] > 0
    ) {
        $availableCarParts[] = $part;
    }
}

/*
 * Készletes alkatrészek csoportosítása
 * a központi kategóriasorrend alapján
 */
$availableCarPartsByCategory = [];

foreach (getPartCategories() as $category) {
    $availableCarPartsByCategory[$category] = [];
}

/*
 * Alkatrészek hozzárendelése a kategóriákhoz
 */
foreach ($availableCarParts as $part) {

    $category = trim(
        (string)($part['category'] ?? '')
    );

    if (isset($availableCarPartsByCategory[$category])) {
        $availableCarPartsByCategory[$category][] = $part;
    }
}

/*
 * Kategórián belüli ABC-rendezés
 */
foreach ($availableCarPartsByCategory as &$categoryParts) {

    usort($categoryParts, function ($a, $b) {

        $nameCompare = strnatcasecmp(
            (string)($a['name'] ?? ''),
            (string)($b['name'] ?? '')
        );

        if ($nameCompare !== 0) {
            return $nameCompare;
        }

        return strnatcasecmp(
            (string)($a['part_number'] ?? ''),
            (string)($b['part_number'] ?? '')
        );
    });
}

unset($categoryParts);

/*
 * CSRF token
 */
$csrfToken = getServiceCsrfToken();


/*
 * Üzenet
 */
$message = '';
$messageType = '';

/*
 * Aktuális legmagasabb kilométeróra-állás
 */
$latestKm = null;

$serviceResult = loadServiceData(
    $userId,
    $carId
);

if ($serviceResult['success']) {

    $serviceData =
        $serviceResult['data'];

    foreach ($serviceData['entries'] as $serviceEntry) {

        if (
            isset($serviceEntry['km']) &&
            $serviceEntry['km'] !== null &&
            is_numeric($serviceEntry['km'])
        ) {

            $entryKm = (int)$serviceEntry['km'];

            if (
                $latestKm === null ||
                $entryKm > $latestKm
            ) {
                $latestKm = $entryKm;
            }
        }
    }
}
/*
 * POST feldolgozása
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /*
     * CSRF ellenőrzés
     */
    if (!verifyServiceCsrf()) {

        $message = 'Érvénytelen kérés.';
        $messageType = 'error';

    } else {

        /*
         * Alapadatok
         */
        $date = trim(
            (string)($_POST['date'] ?? '')
        );

        $kmRaw = trim(
            (string)($_POST['km'] ?? '')
        );

        $type = $_POST['type'] ?? 'simple';

        $title = trim(
            (string)($_POST['title'] ?? '')
        );

        $description = trim(
            (string)($_POST['description'] ?? '')
        );


        /*
         * Típus ellenőrzése
         */
        if (
            $type !== 'simple' &&
            $type !== 'detailed'
        ) {

            $message =
                'Érvénytelen rögzítési mód.';

            $messageType = 'error';

        }


        /*
         * Dátum ellenőrzése
         */
        if ($messageType !== 'error') {

            $dateObject = DateTime::createFromFormat(
                'Y-m-d',
                $date
            );

            $dateErrors =
                DateTime::getLastErrors();

            if (
                $dateObject === false ||
                (
                    $dateErrors !== false &&
                    (
                        $dateErrors['warning_count'] > 0 ||
                        $dateErrors['error_count'] > 0
                    )
                ) ||
                $dateObject->format('Y-m-d') !== $date
            ) {

                $message =
                    'A megadott dátum érvénytelen.';

                $messageType = 'error';

            } elseif (
                $date > date('Y-m-d')
            ) {

                $message =
                    'A szervizbejegyzés dátuma nem lehet jövőbeli.';

                $messageType = 'error';
            }
        }


        /*
         * Megnevezés ellenőrzése
         */
        if (
            $messageType !== 'error' &&
            $title === ''
        ) {

            $message =
                'A megnevezés megadása kötelező.';

            $messageType = 'error';
        }


        /*
         * Kilométer ellenőrzése
         */
        $km = null;

        if ($messageType !== 'error') {

            if ($kmRaw !== '') {

                if (
                    !ctype_digit($kmRaw)
                ) {

                    $message =
                        'A kilométeróra-állás csak egész szám lehet.';

                    $messageType = 'error';

                } else {

                    $km = (int)$kmRaw;

                    if ($km < 0) {

                        $message =
                            'A kilométeróra-állás nem lehet negatív.';

                        $messageType = 'error';
                    }
                }
            }
        }


/*
 * Szervizkönyv betöltése
 */
if ($messageType !== 'error') {

    $serviceResult = loadServiceData(
        $userId,
        $carId
    );


    /*
     * Hibás vagy sérült szervizkönyvet
     * nem kezelünk üresként.
     */
    if (
        !$serviceResult['success']
    ) {

        $message =
            $serviceResult['error'];

        $messageType = 'error';

    } else {

        $serviceData =
            $serviceResult['data'];

		
        /*
         * Dátum- és km-sorrend ellenőrzése
         */
        $orderValidation =
            validateServiceEntryOrder(
                $serviceData['entries'],
                $date,
                $km
            );


        if (
            !$orderValidation['success']
        ) {

            $message =
                $orderValidation['error'];

            $messageType = 'error';
        }
    }
}

/*
 * Bejegyzés előkészítése
 *
 * Az ID-t itt még nem generáljuk.
 * A véglegesítéskor a confirm.php
 * generálja az aktuális adatok alapján.
 */
if ($messageType !== 'error') {

    /*
     * Alap bejegyzés
     */
    $entry = [

        'date' => $date,

        'km' => $km,

        'type' => $type,

        'title' => $title,

        'description' => $description,

        'items' => [],

        'labor_cost' => 0,

        'total_cost' => 0

    ];


            /*
             * Egyszerű rögzítés
             */
            if ($type === 'simple') {

                $totalCostRaw = trim(
                    (string)($_POST['total_cost'] ?? '')
                );


                if ($totalCostRaw === '') {

                    $totalCost = 0;

                } else {

                    /*
                     * Magyar számformátum támogatása
                     */
                    $normalizedCost = str_replace(
                        [' ', ','],
                        ['', '.'],
                        $totalCostRaw
                    );


                    if (
                        !is_numeric($normalizedCost) ||
                        (float)$normalizedCost < 0
                    ) {

                        $message =
                            'A megadott teljes költség érvénytelen.';

                        $messageType = 'error';

                    } else {

                        $totalCost = (float)$normalizedCost;

                        if (
                            floor($totalCost) === $totalCost
                        ) {
                            $totalCost = (int)$totalCost;
                        }
                    }
                }


                if ($messageType !== 'error') {

                    $entry['total_cost'] =
                        $totalCost;
                }
            }


            /*
             * Tételes rögzítés
             */
            if (
                $type === 'detailed' &&
                $messageType !== 'error'
            ) {

                $partNumbers =
                    $_POST['item_part_number'] ?? [];

                $itemNames =
                    $_POST['item_name'] ?? [];

                $quantities =
                    $_POST['item_quantity'] ?? [];

                $unitPrices =
                    $_POST['item_unit_price'] ?? [];

				$itemUnits =
  					$_POST['item_unit'] ?? [];
  				
  				$stockIds =
   				 	$_POST['item_stock_id'] ?? [];

                $items = [];


                /*
                 * Alkatrészsorok feldolgozása
                 */
                $rowCount = max(
                    count($partNumbers),
                    count($itemNames),
                    count($quantities),
                    count($unitPrices),
    				count($itemUnits),
    				count($stockIds)
                );

				$stockUsage = [];

                for (
                    $i = 0;
                    $i < $rowCount;
                    $i++
                ) {

                    $partNumber = trim(
                        (string)($partNumbers[$i] ?? '')
                    );

                    $itemName = trim(
                        (string)($itemNames[$i] ?? '')
                    );

                    $quantityRaw = trim(
                        (string)($quantities[$i] ?? '')
                    );

                    $unitPriceRaw = trim(
                        (string)($unitPrices[$i] ?? '')
                    );
                    
                    $itemUnit = (string)($itemUnits[$i] ?? 'db');
                    
                    $stockId = (int)($stockIds[$i] ?? 0);
                    
                    if ($stockId > 0 && ($_POST['title'] ?? '') !== 'Szerviz') {
    					$message = 'Készletből alkatrész kizárólag Szerviz bejegyzéshez használható.';
    					$messageType = 'error';
    					break;
					}
                    
                    /*
					 * Készletes alkatrész ellenőrzése
					 */

					$stockPart = null;

					if ($stockId > 0) {
    					if (!isset($carPartsById[$stockId])) {
      			 			$message = 'A kiválasztott készletalkatrész nem található.';
        					$messageType = 'error';
        					break;
    					}

    					$stockPart = $carPartsById[$stockId];
					}
					
					if ($stockPart !== null) {
    					$partNumber = (string)($stockPart['part_number'] ?? '');
    					$itemName = (string)($stockPart['name'] ?? '');
    					$itemUnit = (string)($stockPart['unit'] ?? '');
					}

					if (!in_array($itemUnit, ['db', 'l'], true)) {
    					$message = 'Érvénytelen mértékegység.';
    					$messageType = 'error';
    					break;
					}


                    /*
                     * Teljesen üres sor kihagyása
                     */
                    if (
                        $partNumber === '' &&
                        $itemName === '' &&
                        $quantityRaw === '' &&
                        $unitPriceRaw === ''
                    ) {
                        continue;
                    }


                    /*
                     * Alkatrész neve kötelező
                     */
                    if ($itemName === '') {

                        $message =
                            'Minden megadott alkatrészhez meg kell adni a megnevezést.';

                        $messageType = 'error';

                        break;
                    }


                    /*
                     * Mennyiség
                     */
                    if (
                        $quantityRaw === '' ||
                        !is_numeric($quantityRaw) ||
                        (float)$quantityRaw <= 0
                    ) {

                        $message =
                            'Az alkatrész mennyisége érvénytelen.';

                        $messageType = 'error';

                        break;
                    }


                   /*
 * Egységár ellenőrzése
 *
 * Készletes alkatrésznél nincs egységár.
 */
if ($stockPart === null) {

    if (
        $unitPriceRaw === '' ||
        !is_numeric($unitPriceRaw) ||
        (float)$unitPriceRaw < 0
    ) {

        $message =
            'Az alkatrész egységára érvénytelen.';

        $messageType = 'error';

        break;
    }

    $unitPrice = (float)$unitPriceRaw;

} else {

    $unitPrice = 0;
}


                    $quantity =
                        (float)$quantityRaw;

                    /*
                     * Egész értékek tisztítása
                     */
                    if (
                        floor($quantity) === $quantity
                    ) {
                        $quantity = (int)$quantity;
                    }

                    if (
                        floor($unitPrice) === $unitPrice
                    ) {
                        $unitPrice = (int)$unitPrice;
                    }
                    /*
 * Készletmennyiség ellenőrzése
 */
if ($stockPart !== null) {

    $availableQuantity =
        $stockPart['quantity'] ?? null;

    if (
        !is_numeric($availableQuantity) ||
        (float)$availableQuantity <= 0
    ) {
        $message = 'A készletmennyiség érvénytelen.';
        $messageType = 'error';
        break;
    }

    $stockUsage[$stockId] =
        ($stockUsage[$stockId] ?? 0) + (float)$quantity;

    if (
        $stockUsage[$stockId] >
        (float)$availableQuantity + 0.0000001
    ) {
        $message = 'A kiválasztott alkatrészből nincs elegendő készlet.';
        $messageType = 'error';
        break;
    }
}


                    $items[] = [

    'part_number' =>
        $partNumber,

    'name' =>
        $itemName,
        
    'stock_id' =>
        $stockId > 0 ? $stockId : null,

    'quantity' =>
        $quantity,
    
	'unit' =>
    	$itemUnit,

    'unit_price' =>
        $unitPrice,

    'total_price' =>
        $quantity * $unitPrice

];
                }
if (
    $messageType !== 'error' &&
    $type === 'detailed' &&
    count($items) === 0
) {
    $message = 'Részletes bejegyzéshez legalább egy tételt meg kell adni.';
    $messageType = 'error';
}

                /*
                 * Munkadíj
                 */
                if ($messageType !== 'error') {

                    $laborCostRaw = trim(
                        (string)($_POST['labor_cost'] ?? '')
                    );


                    if ($laborCostRaw === '') {

                        $laborCost = 0;

                    } else {

                        $normalizedLabor =
                            str_replace(
                                [' ', ','],
                                ['', '.'],
                                $laborCostRaw
                            );


                        if (
                            !is_numeric($normalizedLabor) ||
                            (float)$normalizedLabor < 0
                        ) {

                            $message =
                                'A munkadíj összege érvénytelen.';

                            $messageType = 'error';

                        } else {

                            $laborCost =
                                (float)$normalizedLabor;
                        }
                    }
                }


                /*
                 * Tételes összeg kiszámítása
                 */
                if ($messageType !== 'error') {

                    $partsTotal = 0;

                    foreach ($items as $item) {

$partsTotal +=
    (float)$item['total_price'];
                    }


                    $totalCost =
                        $partsTotal +
                        $laborCost;


                    if (
                        floor($totalCost) === $totalCost
                    ) {
                        $totalCost =
                            (int)$totalCost;
                    }


                    $entry['items'] =
                        $items;

                    $entry['labor_cost'] =
                        $laborCost;

                    $entry['total_cost'] =
                        $totalCost;
                }
            }


            /*
             * Ha minden rendben van,
             * ideiglenesen SESSION-be tesszük.
             *
             * FONTOS:
             * Itt még NEM írunk JSON-t.
             */
            if ($messageType !== 'error') {

$_SESSION['service_pending_entries'][(string)$userId][(string)$carId] = [
    'user_id' => $userId,
    'car_id' => $carId,
    'entry' => $entry,
    'form' => $_POST
];


                /*
                 * Átirányítás az ellenőrző oldalra
                 */
                header(
    'Location: /service/confirm.php'
    . (
        $targetUserId !== false &&
        $targetUserId !== null
            ? '?user_id=' . (int)$targetUserId . '&car=' . (int)$carId
            : '?car=' . (int)$carId
    )
);
exit;
            }
        }
    }
}
/*
 * Jelzi, hogy az űrlapot egy korábbi
 * confirm.php oldalról töltjük vissza.
 */
$restoredFromPending = false;

$pendingEntry =
    $_SESSION['service_pending_entries'][(string)$userId][(string)$carId]
    ?? null;

if (
    $_SERVER['REQUEST_METHOD'] === 'GET' &&
    is_array($pendingEntry) &&
    (string)($pendingEntry['user_id'] ?? '') === (string)$userId &&
    (int)($pendingEntry['car_id'] ?? 0) === (int)$carId &&
    isset($pendingEntry['form']) &&
    is_array($pendingEntry['form'])
) {
    $_POST = $pendingEntry['form'];
    $restoredFromPending = true;
}
/*
 * Alkatrészsorok megjelenítéséhez
 */
$formItems = [];

if (
    isset($_POST['item_part_number']) &&
    is_array($_POST['item_part_number'])
) {

    $partNumbers =
        $_POST['item_part_number'];

    $itemNames =
        $_POST['item_name'] ?? [];
        
    $stockIds =
    $_POST['item_stock_id'] ?? [];

    $quantities =
        $_POST['item_quantity'] ?? [];
        
    $itemUnits =
    $_POST['item_unit'] ?? [];

    $unitPrices =
        $_POST['item_unit_price'] ?? [];


    $formRowCount =
        count($partNumbers);


    for (
        $i = 0;
        $i < $formRowCount;
        $i++
    ) {

        $formItems[] = [

            'part_number' =>
                (string)($partNumbers[$i] ?? ''),

            'name' =>
                (string)($itemNames[$i] ?? ''),
                
        	'stock_id' => 
        		(int)($stockIds[$i] ?? 0),

            'quantity' =>
                (string)($quantities[$i] ?? ''),
                
            'unit' =>
    			(string)($itemUnits[$i] ?? 'db'),

            'unit_price' =>
                (string)($unitPrices[$i] ?? '')

        ];
    }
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
<style>
.stock-part-picker {
    position: relative;
    width: 100%;
}

.stock-part-picker-trigger {
    width: 100%;
    box-sizing: border-box;
    text-align: left;
    cursor: pointer;
}

.stock-part-picker-trigger {
    display: block;
    width: 100%;
    padding: 5px 10px;
    background: #ffffff !important;
    color: #000000 !important;
    border: 2px solid;
    border-color: #808080 #ffffff #ffffff #808080;
    box-shadow: none !important;
    font: inherit;
    font-weight: normal;
    text-align: left;
    cursor: pointer;
}

.stock-part-picker-trigger::after {
    content: "▼";
    position: absolute;
    right: 7px;
    top: 60%;
    transform: translateY(-50%);
    font-size: 9px;
    color: #000000;
    pointer-events: none;
}

.stock-part-picker-trigger:hover,
.stock-part-picker-trigger:focus {
    background: #ffffff !important;
    color: #000000 !important;
    box-shadow: none !important;
    outline: none;
}

.stock-part-selected-name {
    color: #000000;
}

.stock-part-options {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    width: 100%;
    max-height: 300px;
    overflow-y: auto;
    box-sizing: border-box;
    background: #ffffff;
    border: 1px solid #999999;
    z-index: 1000;
    text-align: left;
}

.stock-part-picker.is-open .stock-part-options {
    display: block;
}

.stock-part-group {
    padding: 6px 8px;
    background: #eeeeee;
    font-weight: bold;
    color: #000000;
}

.stock-part-option {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 7px 8px;
    border: 0;
    background: #ffffff;
    color: #000000;
    text-align: left;
    cursor: pointer;
    box-sizing: border-box;
}

.stock-part-option:hover {
    background: #eeeeee;
}

.stock-part-option-quantity {
    color: green;
    white-space: nowrap;
}
</style>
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
                                    <a href="<?= htmlspecialchars($returnUrl) ?>" class="leftmenu-back">Vissza</a><br>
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
                                            <td class="textv-top" style="padding-bottom:20px;">
                                                <table align="center" class="table-border" width="100%">
                                                    <!-- Cím -->
                                                    <tr>
                                                        <td style="padding:0px;text-align:center;">
                                                            <span class="epc-title"><?php if ($carName !== ''): ?><?= htmlspecialchars($carName) ?> - <?php endif; ?><?= htmlspecialchars($vin) ?> - Új bejegyzés - Szervizkönyv</span>
                                                        </td>
                                                    </tr>
                                                    <!-- Üzenet -->
                                                    <?php if ($message !== ''): ?>
                                                    <tr>
                                                        <td style="padding:20px;text-align:center;">
                                                            <?php if ($messageType === 'success'): ?>
                                                                <span style="color:green;"><?= htmlspecialchars($message) ?></span>
                                                            <?php else: ?>
                                                                <span style="color:red;"><?= htmlspecialchars($message) ?></span>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                    <?php endif; ?>
                                                    <!-- Űrlap -->
                                                    <tr>
														<td style=" padding:20px; text-align:center;">
														<form method="post">
														<input type="hidden" name="car_id" value="<?= (int)$carId ?>">
														<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
														<table align="center" class="pb20">
															<!-- Rögzítés módja -->
															<tr>
																<td class="pr5 epc-text">Rögzítés módja:
																</td>
																<td>
																<table class="table-border text-left">
																	<tr>
																		<label>
																		<td style="vertical-align:middle;"><input type="radio" name="type" value="simple" <?= ( ($_POST['type'] ?? 'simple') === 'simple') ? 'checked' : '' ?> onchange="toggleServiceType()">
																		</td>
																		<td style="padding-left:5px;"><span class="epc-text">Egyszerűsített</span>
																		</td>
																		</label>
																		<label>
																		<td style="padding-left:5px;"><input type="radio" name="type" value="detailed" <?= ( ($_POST['type'] ?? '') === 'detailed') ? 'checked' : '' ?> onchange="toggleServiceType()">
																		</td>
																		<td style="padding-left:5px;"><span class="epc-text">Tételes</span>
																		</td>
																		</label>
																	</tr>
																</table>
																</td>
															</tr>
														</table>
														<table align="center" class="table-border" style="width:100%;">
															<tr>
																<td class="pl10 epc-text row-odd p10 text-left" style="background-color:#bb271a;color:#ffffff;width:100%;text-align:center;">Adatok
																</td>
															</tr>
														</table>
														<table align="center" style="text-align:left;border-spacing:0px;padding-bottom:20px;width:100%;" class="table-border">
															<!-- Dátum -->
															<tr>
																<td style="width:50%;" class="epc-text row-even p5">Dátum:
																</td>
																<td style="width:50%;" class="row-even p5">
																<span class="select-wrapper2"><input type="date" name="date" value="<?= htmlspecialchars( $_POST['date'] ?? date('Y-m-d')) ?>" required></span>
																</td>
															</tr>
															<!-- Kilométer -->
															<tr>
																<td class="pr5 epc-text row-odd p5">Kilométer:
																</td>
																<td class="row-odd p5">
																<input type="number" name="km" min="0" step="1" value="<?= htmlspecialchars( $_POST['km'] ?? '') ?>" placeholder="<?= $latestKm !== null ? htmlspecialchars((string)$latestKm) : '' ?>" required>
																</td>
															</tr>
															<!-- Megnevezés -->
															<tr>
																<td class="pr5 epc-text row-even p5"> Kategória:
																</td>
																<td class="row-even p5">
																<span class="select-wrapper2">
                                                                <select name="title" id="service-entry-category" required>
                                                                   	<option value="Szerviz" <?= (($_POST['title'] ?? 'Szerviz') === 'Szerviz') ? 'selected' : '' ?>>Szerviz</option>
    																<option value="Alkatrész" <?= (($_POST['title'] ?? '') === 'Alkatrész') ? 'selected' : '' ?>>Alkatrész</option>
                                                                </select>
                                                                </span>
																</td>
															</tr>
															<!-- Leírás -->
															<tr>
																<td class="pr5 epc-text row-odd p5">Leírás:
																</td>
																<td class="row-odd p5">
																<textarea name="description" rows="5" style="width:100%;box-sizing:border-box;"><?= htmlspecialchars( $_POST['description'] ?? '') ?></textarea>
																</td>
															</tr>
															<!-- Egyszerű költség -->
															<tr id="simple-cost-row">
																<td class="pr5 epc-text row-even p5">Teljes költség:
																</td>
																<td class="row-even p5">
																<input type="number" name="total_cost" min="0" step="0.01" placeholder="Ft" value="<?= htmlspecialchars(  $_POST['total_cost'] ?? '') ?>">
																</td>
															</tr>
														</table>
														<!-- Tételes rész -->
														<div id="detailed-section" style="display:none;">
														<table id="items-table" align="center" class="servicestable2 table-border" style="width:100%;">
    														<tr>
        														<td class="epc-text p10" style="background-color:#bb271a;color:#ffffff;width:18%;">Cikkszám
        														</td>
        														<td class="epc-text p10" style="background-color:#bb271a;color:#ffffff;width:28%;">Megnevezés
        														</td>
        														<td class="epc-text p10" style="background-color:#bb271a;color:#ffffff;width:13%;">Egységár
       															</td>
        														<td class="epc-text p10" style="background-color:#bb271a;color:#ffffff;width:7%;">Mennyiség
        														</td>
        														<td class="epc-text p10" style="background-color:#bb271a;color:#ffffff;width:7%;">Mértékegység
        														</td>
        														<td class="epc-text p10" style="background-color:#bb271a;color:#ffffff;width:13%;">Összesen
       															</td>
        														<td style="background-color:#bb271a;color:#ffffff;width:100px;">
        														</td>
    														</tr>

<?php foreach ($formItems as $index => $formItem): ?>
<?php
$rowClass = ($index % 2 === 0) ? 'row-even' : 'row-odd';

$stockPart = null;

if (!empty($formItem['stock_id'])) {
    $stockPart = $carPartsById[(int)$formItem['stock_id']] ?? null;
}
?>

<tr class="service-item <?= $rowClass ?>">

<?php if ($stockPart !== null): ?>

    <td class="p5" colspan="2">
        <div class="stock-part-picker">
            <button
                type="button"
                class="stock-part-picker-trigger"
                aria-expanded="false"
            >
                <span class="stock-part-selected-name"><?= htmlspecialchars($formItem['part_number'] . ' – ' . $formItem['name']) ?></span>
                <span class="stock-available-quantity" style="color: green;"></span>
            </button>
            <div class="stock-part-options"></div>
        </div>

        <input type="hidden" name="item_stock_id[]" value="<?= (int)$formItem['stock_id'] ?>">
        <input type="hidden" name="item_part_number[]" value="<?= htmlspecialchars($formItem['part_number']) ?>">
        <input type="hidden" name="item_name[]" value="<?= htmlspecialchars($formItem['name']) ?>">
        <input type="hidden" name="item_unit_price[]" value="0">
    </td>

    <td class="p5">
        <input
            type="number"
            class="stock-item-price"
            value=""
            readonly
            tabindex="-1"
            style="background-color: #eeeeee;"
        >
    </td>

    <td class="p5">
        <input
            type="number"
            name="item_quantity[]"
            min="0.01"
            step="0.01"
            value="<?= htmlspecialchars($formItem['quantity']) ?>"
            required
        >
    </td>

    <td class="p5">
        <input
            type="text"
            class="stock-item-unit"
            value="<?= htmlspecialchars($stockPart['unit'] === 'l' ? 'L' : $stockPart['unit']) ?>"
            readonly
            tabindex="-1"
        >
        <input
            type="hidden"
            name="item_unit[]"
            value="<?= htmlspecialchars($stockPart['unit']) ?>"
        >
    </td>

    <td class="p5">
        <input
            type="number"
            class="stock-item-price"
            value=""
            readonly
            tabindex="-1"
            style="background-color: #eeeeee;"
        >
    </td>

<?php else: ?>

    <td class="p5">
        <input
            type="text"
            name="item_part_number[]"
            value="<?= htmlspecialchars($formItem['part_number']) ?>"
        >
        <input type="hidden" name="item_stock_id[]" value="0">
    </td>

    <td class="p5">
        <input
            type="text"
            name="item_name[]"
            value="<?= htmlspecialchars($formItem['name']) ?>"
        >
    </td>

    <td class="p5">
        <input
            type="number"
            name="item_unit_price[]"
            min="0"
            step="0.01"
            value="<?= htmlspecialchars($formItem['unit_price']) ?>"
        >
    </td>

    <td class="p5">
        <input
            type="number"
            name="item_quantity[]"
            min="0.01"
            step="0.01"
            value="<?= htmlspecialchars($formItem['quantity']) ?>"
        >
    </td>

    <td class="p5">
        <span class="select-wrapper2">
            <select name="item_unit[]">
                <option value="db" <?= ($formItem['unit'] ?? 'db') === 'db' ? 'selected' : '' ?>>Darab (db)</option>
                <option value="l" <?= ($formItem['unit'] ?? 'db') === 'l' ? 'selected' : '' ?>>Liter (L)</option>
            </select>
        </span>
    </td>

    <td class="p5">
        <input type="number" class="item-total-price" readonly>
    </td>

<?php endif; ?>

    <td class="textv-center">
        <button
            type="button"
            class="service-item-delete"
            onclick="removeServiceItem(this)"
        >
            − Törlés
        </button>
    </td>

</tr>

<?php endforeach; ?>


</table>
														<table align="center" class="table-border" style="margin-top:5px;">
    														<tr>
        														<td id="service-item-source-cell" class="textv-center p5" style="<?= (($_POST['title'] ?? 'Szerviz') === 'Szerviz') ? '' : 'display:none;' ?> padding-left:5px;padding-right:5px;background-color:#cccccc;">
        														<span class="select-wrapper2">
            													<select id="service-item-source">
                													<option value="new">Új alkatrész</option>
                													<option value="stock">Készletről</option>
            													</select>
            													</span>
        														</td>
        														<td class="textv-center" style="padding-left:5px;">
            													<button type="button" onclick="addServiceItem()"> + Alkatrész hozzáadása
            													</button>
        														</td>
    														</tr>
														</table>
														</td>
													</tr>
												</table>
												</div>
												<div id="labor-cost-section">
												<table class="table-border text-center" width="100%">
                                                    <tr>
                                                    	<td style="padding:20px;text-align:center;">
														<table align="center" class="table-border" style="width:100%;">
															<tr>
																<td class="pl10 epc-text row-odd p10 text-left" style="background-color:#bb271a;color:#ffffff;width:100%;text-align:center;">Munkadíj
																</td>
															</tr>
														</table>
														<table align="center" class="table-border" style="width:100%;">
															<tr>
																<td class="pr5 row-even p5 epc-text" width="100">Munkadíj:
																</td>
																<td class="row-even p5" style="width:50%;">
																<input type="number" name="labor_cost" min="0" step="0.01" placeholder="Ft" value="<?= htmlspecialchars( $_POST['labor_cost'] ?? '' ) ?>">
																</td>
															</tr>
														</table>
														</td>
													</tr>
												</table>
												</div>
												<table class="table-border text-center pb20">
													<tr>
														<td>
														<button type="submit">Szervizbejegyzés mentése
														</button>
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
</table><script>

function toggleServiceType()
{
    const selected =
        document.querySelector(
            'input[name="type"]:checked'
        );

    if (!selected) {
        return;
    }


    const detailed =
        selected.value === 'detailed';


    const detailedSection =
        document.getElementById(
            'detailed-section'
        );


    const simpleCostRow =
        document.getElementById(
            'simple-cost-row'
        );

	const laborCostSection =
    	document.getElementById(
        'labor-cost-section'
   		);

    if (detailed) {

        detailedSection.style.display = '';

        simpleCostRow.style.display = 'none';
        
    	laborCostSection.style.display = '';

    } else {

        detailedSection.style.display = 'none';

        simpleCostRow.style.display = '';

    	laborCostSection.style.display = 'none';
    }
}

function toggleServiceItemSource()
{
    const category =
        document.getElementById('service-entry-category');

    const sourceCell =
        document.getElementById('service-item-source-cell');

    const sourceSelect =
        document.getElementById('service-item-source');

    if (!category || !sourceCell || !sourceSelect) {
        return;
    }

    const isService = category.value === 'Szerviz';

    sourceCell.style.display =
        isService ? '' : 'none';

    if (!isService) {
        sourceSelect.value = 'new';
    }
}

function updateServiceCategoryLock()
{
    const categorySelect = document.getElementById(
        'service-entry-category'
    );

    if (!categorySelect || !categorySelect.form) {
        return;
    }

    const stockIds = document.querySelectorAll(
        '#items-table input[name="item_stock_id[]"]'
    );

    const hasStockPart = Array.from(stockIds).some(
        function (input) {
            return Number(input.value) > 0;
        }
    );

    const form = categorySelect.form;

    let hiddenTitle = form.querySelector(
        'input[type="hidden"][name="title"]'
    );

    if (hasStockPart) {

        categorySelect.value = 'Szerviz';
        categorySelect.disabled = true;
        categorySelect.removeAttribute('name');

        if (!hiddenTitle) {
            hiddenTitle = document.createElement('input');
            hiddenTitle.type = 'hidden';
            hiddenTitle.name = 'title';
            form.appendChild(hiddenTitle);
        }

        hiddenTitle.value = 'Szerviz';

    } else {

        categorySelect.disabled = false;
        categorySelect.name = 'title';

        if (hiddenTitle) {
            hiddenTitle.remove();
        }
    }
}

const stockPartsByCategory = <?= json_encode(
    $availableCarPartsByCategory,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
) ?>;

/*
 * Készletes alkatrészsor hozzáadása.
 */
function addStockServiceItem()
{
    const table = document.getElementById('items-table');

    const row = document.createElement('tr');
    row.className = 'service-item';

    const itemRows = table.querySelectorAll('tr.service-item');
    const newIndex = itemRows.length;

    row.classList.add(
        newIndex % 2 === 0 ? 'row-even' : 'row-odd'
    );

    row.innerHTML = `
        <td class="p5" colspan="2">
            <div class="stock-part-picker">

                <button
                    type="button"
                    class="stock-part-picker-trigger"
                    aria-expanded="false"
                >
                    <span class="stock-part-selected-name">
                        -- Válassz alkatrészt --
                    </span>
                    <span
                        class="stock-available-quantity"
                        style="color: green;"
                    ></span>
                </button>

                <div class="stock-part-options"></div>

            </div>

            <input type="hidden" name="item_stock_id[]" value="">
            <input type="hidden" name="item_part_number[]" value="">
            <input type="hidden" name="item_name[]" value="">
            <input type="hidden" name="item_unit_price[]" value="0">
        </td>

        <td class="p5">
        <input
        type="number"
        class="stock-item-price"
        value=""
        readonly
        tabindex="-1"
        style="background-color: #eeeeee;"
    >
    	</td>

        <td class="p5">
            <input
                type="number"
                name="item_quantity[]"
                min="0.01"
                step="0.01"
                value="1"
                required
            >
        </td>

        <td class="p5">
            <input type="text" class="stock-item-unit" value="" readonly tabindex="-1">
            <input type="hidden" name="item_unit[]" value="">
        </td>

        <td class="p5">
        <input
        type="number"
        class="stock-item-price"
        value=""
        readonly
        tabindex="-1"
        style="background-color: #eeeeee;"
    >
    	</td>

        <td class="textv-center">
            <button
                type="button"
                class="service-item-delete"
                onclick="removeServiceItem(this)"
            >
                − Törlés
            </button>
        </td>
    `;

    const picker = row.querySelector('.stock-part-picker');
    const trigger = picker.querySelector('.stock-part-picker-trigger');
    const optionsContainer = picker.querySelector('.stock-part-options');

    // A választó megnyitása és bezárása.
    trigger.addEventListener('click', function () {
        const isOpen = picker.classList.toggle('is-open');

        trigger.setAttribute('aria-expanded', String(isOpen));
    });

    // Kategóriák és alkatrészek létrehozása.
    Object.entries(stockPartsByCategory).forEach(
        function ([category, parts]) {

            if (parts.length === 0) {
                return;
            }

            const group = document.createElement('div');
            group.className = 'stock-part-group';
            group.textContent = category;

            optionsContainer.appendChild(group);

            parts.forEach(function (part) {

                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'stock-part-option';

                option.dataset.id = part.id;
                option.dataset.partNumber = part.part_number;
                option.dataset.name = part.name;
                option.dataset.unit = part.unit;
                option.dataset.quantity = part.quantity;

                const name = document.createElement('span');
                name.textContent =
                    part.part_number + ' – ' + part.name;

                const quantity = document.createElement('span');
                quantity.className = 'stock-part-option-quantity';

                const formattedQuantity =
                    Number.isInteger(Number(part.quantity))
                        ? Number(part.quantity)
                        : Number(part.quantity).toFixed(2);

                quantity.textContent =
                    'Elérhető: ' + formattedQuantity +
                    (part.unit === 'l' ? ' L' : ' db');

                option.appendChild(name);
                option.appendChild(quantity);

                option.addEventListener('click', function () {
                    updateStockServiceItem(option);
                });

                optionsContainer.appendChild(option);
            });
        }
    );

    const quantityInput = row.querySelector(
        'input[name="item_quantity[]"]'
    );

    quantityInput.addEventListener('input', function () {
        enforceStockQuantityLimit(quantityInput);
    });

    table.appendChild(row);

    updateServiceItemRows();
}


function initializeRestoredStockPicker(row)
{
    const picker = row.querySelector('.stock-part-picker');
    const trigger = picker.querySelector('.stock-part-picker-trigger');
    const optionsContainer = picker.querySelector('.stock-part-options');

    trigger.addEventListener('click', function () {
        const isOpen = picker.classList.toggle('is-open');
        trigger.setAttribute('aria-expanded', String(isOpen));
    });

    Object.entries(stockPartsByCategory).forEach(
        function ([category, parts]) {

            if (parts.length === 0) {
                return;
            }

            const group = document.createElement('div');
            group.className = 'stock-part-group';
            group.textContent = category;

            optionsContainer.appendChild(group);

            parts.forEach(function (part) {

                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'stock-part-option';

                option.dataset.id = part.id;
                option.dataset.partNumber = part.part_number;
                option.dataset.name = part.name;
                option.dataset.unit = part.unit;
                option.dataset.quantity = part.quantity;

                const name = document.createElement('span');
                name.textContent = part.part_number + ' – ' + part.name;

                const quantity = document.createElement('span');
                quantity.className = 'stock-part-option-quantity';

                const formattedQuantity =
                    Number.isInteger(Number(part.quantity))
                        ? Number(part.quantity)
                        : Number(part.quantity).toFixed(2);

                quantity.textContent =
                    'Elérhető: ' + formattedQuantity +
                    (part.unit === 'l' ? ' L' : ' db');

                option.appendChild(name);
                option.appendChild(quantity);

                option.addEventListener('click', function () {
                    updateStockServiceItem(option);
                });

                optionsContainer.appendChild(option);
            });
        }
    );

    const quantityInput = row.querySelector(
        'input[name="item_quantity[]"]'
    );

    quantityInput.addEventListener('input', function () {
        enforceStockQuantityLimit(quantityInput);
    });
}


function enforceStockQuantityLimit(quantityInput)
{
    updateStockQuantityLimits();

    const maxQuantity = parseFloat(quantityInput.max);
    const enteredQuantity = parseFloat(quantityInput.value);

    if (
        Number.isFinite(maxQuantity) &&
        Number.isFinite(enteredQuantity) &&
        enteredQuantity > maxQuantity
    ) {
        quantityInput.value = maxQuantity;

        updateStockQuantityLimits();
    }
}

function updateStockQuantityLimits()
{
    const rows = document.querySelectorAll(
        '#items-table tr.service-item'
    );

    const availableById = {};
    const usedById = {};

    Object.values(stockPartsByCategory).forEach(function (parts) {
        parts.forEach(function (part) {
            availableById[String(part.id)] =
                parseFloat(part.quantity);
        });
    });

    rows.forEach(function (row) {

        const stockId = row.querySelector(
            'input[name="item_stock_id[]"]'
        ).value;

        if (!stockId) {
            return;
        }

        const quantityInput = row.querySelector(
            'input[name="item_quantity[]"]'
        );

        const quantity = parseFloat(quantityInput.value) || 0;

        usedById[stockId] =
            (usedById[stockId] || 0) + quantity;
    });

    rows.forEach(function (row) {

        const stockId = row.querySelector(
            'input[name="item_stock_id[]"]'
        ).value;

        if (!stockId || availableById[stockId] === undefined) {
            return;
        }

        const quantityInput = row.querySelector(
            'input[name="item_quantity[]"]'
        );

        const currentQuantity =
            parseFloat(quantityInput.value) || 0;

        const otherUsage =
            usedById[stockId] - currentQuantity;

        const remainingQuantity =
            Math.max(0, availableById[stockId] - otherUsage);

        quantityInput.max = remainingQuantity;
        
        const availableLabel = row.querySelector(
    '.stock-available-quantity'
);

if (availableLabel) {
    const unit = row.querySelector(
        'input[name="item_unit[]"]'
    ).value;

    const formattedQuantity =
        Number.isInteger(remainingQuantity)
            ? remainingQuantity
            : remainingQuantity.toFixed(2);

    availableLabel.textContent =
        '– Elérhető: ' + formattedQuantity +
        (unit === 'l' ? ' L' : ' db');
}
    });
}

/*
 * Készletes alkatrész kiválasztásakor
 * a kapcsolódó adatok betöltése.
 */
 
 function updateStockServiceItem(option)
{
    const row = option.closest('tr.service-item');

    if (!row) {
        return;
    }

    const quantityInput = row.querySelector(
        'input[name="item_quantity[]"]'
    );

    row.querySelector('input[name="item_stock_id[]"]').value =
        option.dataset.id;
        
    updateServiceCategoryLock();

    row.querySelector('input[name="item_part_number[]"]').value =
        option.dataset.partNumber;

    row.querySelector('input[name="item_name[]"]').value =
        option.dataset.name;

    row.querySelector('input[name="item_unit[]"]').value =
        option.dataset.unit;

row.querySelector('.stock-item-unit').value =
    option.dataset.unit === 'l' ? 'L' : option.dataset.unit;

    row.querySelector('.stock-part-selected-name').textContent =
        option.dataset.partNumber + ' – ' + option.dataset.name;

    const picker = option.closest('.stock-part-picker');

    picker.classList.remove('is-open');

    picker.querySelector('.stock-part-picker-trigger')
        .setAttribute('aria-expanded', 'false');

    quantityInput.value = 1;

    enforceStockQuantityLimit(quantityInput);
}

/*
 * Új alkatrészsor hozzáadása.
 */
function addServiceItem()
{
    const source =
        document.getElementById(
            'service-item-source'
        ).value;

    if (source === 'stock') {
        addStockServiceItem();
        return;
    }

    const table =
        document.getElementById(
            'items-table'
        );


    /*
     * Új alkatrészsor létrehozása.
     */
    const row =
        document.createElement('tr');


    row.className =
        'service-item';


    /*
     * Meglévő alkatrészsorok száma.
     */
    const itemRows =
        table.querySelectorAll(
            'tr.service-item'
        );


    const newIndex =
        itemRows.length + 1;


    /*
     * Háttérszín.
     */
    if (newIndex % 2 === 1) {

        row.classList.add(
            'row-even'
        );

    } else {

        row.classList.add(
            'row-odd'
        );

    }


    /*
     * Új sor tartalma.
     *
     * Mivel ez nem az első sor,
     * ezért kap törlés gombot.
     */
    row.innerHTML = `
        <td class="p5">
            <input type="text" name="item_part_number[]">
            <input type="hidden" name="item_stock_id[]" value="">
        </td>

        <td class="p5">
            <input type="text" name="item_name[]">
        </td>

        <td class="p5">
            <input type="number" name="item_unit_price[]" min="0" step="0.01">
        </td>

        <td class="p5">
            <input type="number" name="item_quantity[]" min="0.01" step="0.01" value="1">
        </td>
        <td class="p5">
   		<span class="select-wrapper2">
    	<select name="item_unit[]">
        	<option value="db" selected>Darab (db)</option>
        	<option value="l">Liter (L)</option>
    	</select>
    	</span>
		</td>
        <td class="p5">
    	<input type="number" class="item-total-price" readonly>
		</td>

        <td class="textv-center">
            <button
                type="button"
                class="service-item-delete"
                onclick="removeServiceItem(this)"
            >
                − Törlés
            </button>
        </td>
    `;


    /*
     * Új sor hozzáadása.
     */
    table.appendChild(row);


    /*
     * Sorok frissítése.
     */
    updateServiceItemRows();
    
    updateStockQuantityLimits();
}


/*
 * Alkatrészsor törlése.
 */
function removeServiceItem(button)
{
    const row =
        button.closest(
            'tr.service-item'
        );


    if (!row) {
        return;
    }


    /*
     * Sor törlése.
     */
    row.remove();
	updateServiceCategoryLock();

    /*
     * Sorok újrarendezése.
     */
    updateServiceItemRows();
    
    updateStockQuantityLimits();
}


/*
 * Alkatrészsorok frissítése.
 *
 * - háttérszínek
 * - törlés gombok
 *
 * Az első sorban SOHA nincs
 * törlés gomb.
 */
function updateServiceItemRows()
{
    const table =
        document.getElementById(
            'items-table'
        );


    const allRows =
        table.querySelectorAll(
            'tr.service-item'
        );


    allRows.forEach(
        function (itemRow, index) {

            /*
             * Régi háttérszínek eltávolítása.
             */
            itemRow.classList.remove(
                'row-odd',
                'row-even'
            );


            /*
             * Háttérszín beállítása.
             */
            if (index % 2 === 0) {

                itemRow.classList.add(
                    'row-even'
                );

            } else {

                itemRow.classList.add(
                    'row-odd'
                );

            }


            /*
             * Meglévő törlés gomb keresése.
             */
            const deleteButton =
                itemRow.querySelector(
                    '.service-item-delete'
                );



            /*
             * Minden további sor:
             *
             * legyen törlés gomb.
             */
            if (!deleteButton) {

                const cell =
                    document.createElement(
                        'td'
                    );


                cell.className =
                    'p5 textv-center';


                cell.innerHTML = `
                    <button
                        type="button"
                        class="service-item-delete"
                        onclick="removeServiceItem(this)"
                    >
                        − Törlés
                    </button>
                `;


                itemRow.appendChild(cell);
            }

        }
    );
}


/*
 * Oldal betöltésekor beállítjuk
 * a rögzítés módját és a sorokat.
 */
document.addEventListener(
    'DOMContentLoaded',
    function () {

        toggleServiceType();
        
        const categorySelect =
    document.getElementById('service-entry-category');

if (categorySelect) {
    categorySelect.addEventListener(
        'change',
        toggleServiceItemSource
    );
}

updateServiceCategoryLock();
toggleServiceItemSource();

// Nyitott készletválasztók bezárása külső kattintásra.
document.addEventListener('click', function (event) {

    document.querySelectorAll(
        '.stock-part-picker.is-open'
    ).forEach(function (picker) {

        if (!picker.contains(event.target)) {

            picker.classList.remove('is-open');

            picker.querySelector(
                '.stock-part-picker-trigger'
            ).setAttribute('aria-expanded', 'false');

        }

    });

});

        updateServiceItemRows();
        
        const stockRows = document.querySelectorAll(
    '#items-table tr.service-item'
);

stockRows.forEach(function (row) {

    const stockIdInput = row.querySelector(
        'input[name="item_stock_id[]"]'
    );

    if (
        stockIdInput &&
        Number(stockIdInput.value) > 0 &&
        row.querySelector('.stock-part-picker')
    ) {
        initializeRestoredStockPicker(row);
    }
});

updateStockQuantityLimits();

        updateAllServiceItemTotals();

    }
);
function updateServiceItemTotal(row)
{
    const quantityInput =
        row.querySelector(
            'input[name="item_quantity[]"]'
        );

    const unitPriceInput =
        row.querySelector(
            'input[name="item_unit_price[]"]'
        );

    const totalInput =
        row.querySelector(
            '.item-total-price'
        );

    if (
        !quantityInput ||
        !unitPriceInput ||
        !totalInput
    ) {
        return;
    }

    const quantity =
        parseFloat(quantityInput.value) || 0;

    const unitPrice =
        parseFloat(unitPriceInput.value) || 0;

    const total =
        quantity * unitPrice;

    totalInput.value =
        total > 0
            ? total
            : '';
}


function updateAllServiceItemTotals()
{
    const rows =
        document.querySelectorAll(
            'tr.service-item'
        );

    rows.forEach(
        function (row) {
            updateServiceItemTotal(row);
        }
    );
}


document.addEventListener(
    'input',
    function (event) {

        if (
            event.target.matches(
                'input[name="item_quantity[]"], input[name="item_unit_price[]"]'
            )
        ) {
            const row =
                event.target.closest(
                    'tr.service-item'
                );

            if (row) {
                updateServiceItemTotal(row);
            }
        }

    }
);

</script>
</body>
</html>
