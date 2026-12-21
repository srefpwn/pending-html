<?php

if (!defined('APP_INIT')) {
    http_response_code(403);
    exit;
}

$backUrl = '/cars/';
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
                                    <a href="<?= htmlspecialchars($backUrl) ?>" class="leftmenu-back">Vissza</a><br>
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
                                        <table align="left" class="table-border" width="100%">
                                            <!-- Cím -->
                                            <tr>
                                                <td style="padding:0px;text-align:center;">
                                                <span class="epc-title">A kért oldal nem található.</span>
                                                </td>
                                            </tr>
                                        </table>
                                        </td>
                                    </tr>
                                </table>
                                </td>
                            </tr>
                            <tr>
                                <td>
                                <table align="left" width="100%" class="table-border">
                                    <tr>
                                        <td class="textv-top">
                                        <table align="left" class="table-border" width="100%" style="min-height:400px;">
                                            <!-- Cím -->
                                            <tr>
                                                <td style="padding:0px;text-align:center;">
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