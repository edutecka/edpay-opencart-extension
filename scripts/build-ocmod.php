<?php
$repo = dirname(__DIR__);
$output = $argv[1] ?? '';
if ($output === '') {
	fwrite(STDERR, "Usage: build-ocmod.php /path/to/edpay-opencart.ocmod.zip\n");
	exit(2);
}
if (!class_exists('ZipArchive')) {
	fwrite(STDERR, "PHP ZipArchive is required to build the OpenCart installer package.\n");
	exit(2);
}
$output = (str_starts_with($output, '/') ? $output : getcwd() . '/' . $output);
$directory = dirname($output);
if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
	fwrite(STDERR, "Unable to create package output directory.\n");
	exit(1);
}
$files = [
	'install.xml' => 'install.xml',
	'admin/controller/extension/payment/edpay.php' => 'upload/admin/controller/extension/payment/edpay.php',
	'admin/language/en-gb/extension/payment/edpay.php' => 'upload/admin/language/en-gb/extension/payment/edpay.php',
	'admin/model/extension/payment/edpay.php' => 'upload/admin/model/extension/payment/edpay.php',
	'admin/view/template/extension/payment/edpay.twig' => 'upload/admin/view/template/extension/payment/edpay.twig',
	'catalog/controller/extension/payment/edpay.php' => 'upload/catalog/controller/extension/payment/edpay.php',
	'catalog/language/en-gb/extension/payment/edpay.php' => 'upload/catalog/language/en-gb/extension/payment/edpay.php',
	'catalog/model/extension/payment/edpay.php' => 'upload/catalog/model/extension/payment/edpay.php',
	'catalog/view/theme/default/template/extension/payment/edpay.twig' => 'upload/catalog/view/theme/default/template/extension/payment/edpay.twig',
	'system/library/edpay_webhook_verifier.php' => 'upload/system/library/edpay_webhook_verifier.php',
];
$zip = new ZipArchive();
if ($zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
	fwrite(STDERR, "Unable to create package archive.\n");
	exit(1);
}
foreach ($files as $source => $entry) {
	$path = $repo . '/' . $source;
	if (!is_file($path)) {
		$zip->close();
		@unlink($output);
		fwrite(STDERR, "Required package file is missing: {$source}\n");
		exit(1);
	}
	$zip->addFile($path, $entry);
}
$zip->close();
echo "Built OpenCart 3.0.3.8-targeted package: {$output}\n";
