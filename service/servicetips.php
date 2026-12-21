<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/init.php';
require_once __DIR__ . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/epc/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/navigation.php';

/*
 * Bejelentkezés
 */
$userId = requireLogin();


/*
 * Autó ID
 */
$carId = filter_input(
    INPUT_GET,
    'car',
    FILTER_VALIDATE_INT
);

if (
    $carId === false ||
    $carId === null ||
    $carId <= 0
) {
    denyAccess();
}


/*
 * Autó jogosultság
 */
$car = requireServiceCar($carId);




/*
 * Saját oldalra való visszatérési cím
 */
if (empty($_GET['back'])) {

    $_GET['back'] =
        '/service/servicetips.php?car=' .
        urlencode($carId);
}


/*
 * Navigáció
 */
require_once $_SERVER['DOCUMENT_ROOT'] . '/navigation.php';

/*
 * Szervizadatok betöltése
 */
$serviceResult = loadServiceData(
    $userId,
    $carId
);


/*
 * Sérült szervizkönyv
 */
if (!$serviceResult['success']) {

    http_response_code(500);

    $serviceError =
        $serviceResult['error']
        ?? 'A szervizkönyv nem tölthető be.';

    require __DIR__ . '/service_error.php';

    exit;
}


/*
 * Autó adatai
 */
$carName = trim(
    (string)($car['name'] ?? '')
);

$vin = (string)(
    $car['vin'] ?? ''
);

/*
 * Service Tips konfiguráció
 *
 * A funkció engedélyezése és a modellhez tartozó
 * Service Tips JSON a VIN konfigurációból érkezik.
 */

$vinConfig = getCarConfig($car);

$serviceTipsEnabled =
    is_array($vinConfig) &&
    (int)($vinConfig['servicetips_enable'] ?? 0) === 1;

$serviceTipsData = null;

if (
    is_array($vinConfig) &&
    (int)($vinConfig['servicetips_enable'] ?? 0) === 1
) {

    $series = trim(
        (string)($vinConfig['series'] ?? '')
    );

    $modelCode = trim(
        (string)($vinConfig['model_code'] ?? '')
    );

    if ($series !== '' && $modelCode !== '') {

$brand = trim((string)($car['brand'] ?? ''));
$model = trim((string)($car['model'] ?? ''));
$series = trim((string)($series ?? ''));
$modelCode = trim((string)($modelCode ?? ''));

$jsonFile = null;

if (
    $brand !== '' &&
    $model !== '' &&
    $series !== '' &&
    $modelCode !== ''
) {
    $jsonFile =
        $_SERVER['DOCUMENT_ROOT']
        . '/data/service/servicetips/'
        . strtolower($brand)
        . '/'
        . strtolower($model)
        . '/'
        . strtolower($series)
        . '/'
        . strtolower($modelCode)
        . '.json';
}

       if ($jsonFile !== null && is_file($jsonFile)) {

            $json = file_get_contents($jsonFile);

            if ($json !== false) {

                $decoded = json_decode(
                    $json,
                    true
                );

                if (
                    is_array($decoded) &&
                    isset($decoded['topics']) &&
                    is_array($decoded['topics']) &&
                    count($decoded['topics']) > 0
                ) {
                    $serviceTipsData = $decoded;
                }
            }
        }
    }
}


/*
 * EPC konfiguráció meghatározása VIN alapján
 */
$epcConfig = null;
$epcPartNumbers = [];
$epcEnabled = false;

if (is_array($vinConfig)) {

    $epcEnabled =
        (int)($vinConfig['epc_enable'] ?? 0) === 1;

    if ($epcEnabled) {

        $brand = trim((string)($car['brand'] ?? ''));
        $model = trim((string)($car['model'] ?? ''));
        $series = trim((string)($vinConfig['series'] ?? ''));
        $modelCode = trim((string)($vinConfig['model_code'] ?? ''));
        $bodyCode = trim((string)($vinConfig['body_code'] ?? ''));
        $trimCode = trim((string)($vinConfig['trim_code'] ?? ''));

        foreach ($configs as $item) {

            if (
                ($item['brand'] ?? '') === $brand &&
                ($item['model'] ?? '') === $model &&
                ($item['series'] ?? '') === $series &&
                ($item['model_code'] ?? '') === $modelCode &&
                ($item['body_code'] ?? '') === $bodyCode &&
                ($item['trim_code'] ?? '') === $trimCode
            ) {
                $epcConfig = $item;
                break;
            }
        }
    }
}

/*
 * EPC JSON betöltése
 *
 * Csak akkor töltjük be, ha az adott autónál
 * az EPC használata engedélyezett.
 */

if (
    $epcEnabled &&
    $epcConfig !== null &&
    isset($epcConfig['epc_json'])
) {

    $epcJsonFile =
        $epcConfig['epc_json'];

    if (is_file($epcJsonFile)) {

        $epcJson =
            file_get_contents($epcJsonFile);

        if ($epcJson !== false) {

            $epcData =
                json_decode(
                    $epcJson,
                    true
                );

            /*
             * Cikkszámok kigyűjtése
             */

            if (is_array($epcData)) {

                foreach ($epcData as $category) {

                    if (
                        !isset($category['parts']) ||
                        !is_array($category['parts'])
                    ) {
                        continue;
                    }

                    foreach ($category['parts'] as $part) {

                        if (
                            isset($part['part_number']) &&
                            $part['part_number'] !== ''
                        ) {

                            $epcPartNumbers[
                                (string)$part['part_number']
                            ] = true;
                        }
                    }
                }
            }
        }
    }
}


?>

<html>
<head>
    <title>RichCars - Szervizkönyv</title>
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
                                <a href="<?= htmlspecialchars($returnUrl) ?>" class="leftmenu-back">Vissza</a>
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
                                    <table align="left" width="100%" class="table-border" style="min-height:270px;">
                                        <tr>
                                            <td class="textv-top">
                                                <table align="center" class="table-border" width="100%">
                                                    <!-- Cím -->
                                                    <tr>
                                                        <td style="padding:0px;text-align:center;">
                                                        <span class="epc-title">
                                                        <?php if ($carName !== ''): ?><?= htmlspecialchars($carName) ?> - <?php endif; ?><?= htmlspecialchars($vin) ?> - Szerviz információk - Szervizkönyv
														</span>
														</td>
													</tr>
													<?php if ($serviceTipsData === null): ?>
                                                    <tr>
                                                        <td style="padding:20px;text-align:center; min-height:250px">
                                                        <span class="epc-title2">
                                                        A kiválasztott autóhoz nem áll rendelkezésre Szerviz információ.
														</span>
														</td>
													</tr>
													<?php endif; ?>
													<tr>
            											<td style="padding:20px;text-align:center;">
<?php if ($serviceTipsData !== null): ?>
    <?php foreach ($serviceTipsData['topics'] as $topic): ?>
        <?php
        $topicTitle = trim(
            (string)($topic['title'] ?? '')
        );
        $items = $topic['items'] ?? [];
        if (
            $topicTitle === '' ||
            !is_array($items)
        ) {
            continue;
        }
        ?>
        												<table align="center" class="table-border" style="width:100%;">
                   		 									<tr>
                        										<td class="pl10 epc-text row-odd p10 text-left" style="background-color:#bb271a;color:#ffffff;width:100%;text-align:center;">
                        										<?= htmlspecialchars($topicTitle) ?>
                        										</td>
                    										</tr>
                										</table>
                										<table align="center" style="text-align:left;border-spacing:0px;padding-bottom:20px;width:100%;" class="table-border">
                    <?php foreach ($items as $index => $item): ?>
                        <?php
                        $label = trim(
                            (string)($item['label'] ?? '')
                        );
                        $value = trim(
                            (string)($item['value'] ?? '')
                        );
                        if ($label === '') {
                            continue;
                        }
                        $rowClass =
                            ($index % 2 === 0)
                            ? 'row-even'
                            : 'row-odd';
                        ?>
                       	 									<tr>
                            									<td class="pr5 epc-text <?= $rowClass ?> p5 pl10">
                            									<?= htmlspecialchars($label) ?>:
                            									</td>
                            									<td class="epc-text <?= $rowClass ?> p5 text-right pr10">      
<?php if (($item['type'] ?? 'text') === 'part_number'): ?>
    <?php if (
        $epcEnabled &&
        isset($epcPartNumbers[$value])
    ): ?>
       	 														<a href="/epc/search.php?brand=<?= urlencode($epcConfig['brand']) ?>&model=<?= urlencode($epcConfig['model']) ?>&series=<?= urlencode($epcConfig['series']) ?>&model_code=<?= urlencode($epcConfig['model_code']) ?>&body_code=<?= urlencode($epcConfig['body_code']) ?>&trim_code=<?= urlencode($epcConfig['trim_code']) ?>&car=<?= (int)$carId ?>&part_number=<?= urlencode($value) ?><?= $navigationParams ?>"><?= htmlspecialchars($value) ?>
        														</a>
    <?php else: ?>
        <?= htmlspecialchars($value) ?>
    <?php endif; ?>
<?php else: ?>
    <?= htmlspecialchars($value) ?>
<?php endif; ?>
                            									</td>
                        									</tr>
                    <?php endforeach; ?>
                										</table>
    <?php endforeach; ?>
<?php endif; ?>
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