<?php
/**
 * Собирает ocn_yml.ocmod.zip из каталога ocn_yml.ocmod.
 * Нужен только каталог ocn/yml: ни ядро, ни другие пакеты сборщик не читает.
 * Рабочее дерево не меняется.
 *
 * php ocn/yml/build.php
 */

$scriptDir = realpath(__DIR__);

if ($scriptDir === false) {
	fwrite(STDERR, "Не удалось определить каталог скрипта.\n");
	exit(1);
}

$packageRoot = $scriptDir . DIRECTORY_SEPARATOR . 'ocn_yml.ocmod';
$installPath = $packageRoot . DIRECTORY_SEPARATOR . 'install.json';
$installRaw = file_get_contents($installPath);

if ($installRaw === false) {
	fwrite(STDERR, "Не удалось прочитать install.json\n");
	exit(1);
}

$install = json_decode($installRaw, true);

if (!is_array($install) || ($install['code'] ?? '') !== 'ocn_yml' || !is_string($install['version'] ?? null) || $install['version'] === '') {
	fwrite(STDERR, "В install.json нет кода ocn_yml и версии.\n");
	exit(1);
}

// SemVer 2.0, включая предварительные выпуски: 1.0.0-beta.1, 1.0.0.
if (!preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-((?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)(?:\.(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*))*))?(?:\+([0-9a-zA-Z-]+(?:\.[0-9a-zA-Z-]+)*))?$/D', $install['version'])) {
	fwrite(STDERR, "Версия {$install['version']} не по SemVer.\n");
	exit(1);
}

$compatibility = $install['compatibility'] ?? null;

if (!is_array($compatibility) || !preg_match('/^\d+(\.\d+)+$/D', (string)($compatibility['opencart_min'] ?? '')) || !preg_match('/^\d+\.\d+$/D', (string)($compatibility['php_min'] ?? '')) || !is_array($compatibility['opencart_tested'] ?? null)) {
	fwrite(STDERR, "В install.json нет блока compatibility: opencart_min, opencart_tested, php_min.\n");
	exit(1);
}

$kitFiles = verifyKit($packageRoot);

$buildRoot = $scriptDir . DIRECTORY_SEPARATOR . 'build';
$stagingDir = $buildRoot . DIRECTORY_SEPARATOR . 'staging';
$distDir = $scriptDir . DIRECTORY_SEPARATOR . 'dist';
$zipPath = $distDir . DIRECTORY_SEPARATOR . 'ocn_yml.ocmod.zip';

removeTree($buildRoot);

if (!mkdir($stagingDir, 0777, true) && !is_dir($stagingDir)) {
	fwrite(STDERR, "Не удалось создать каталог сборки.\n");
	exit(1);
}

$copied = copyPackage($packageRoot, $stagingDir);
// The theme and module updaters both allow this directory in standalone archives.
$licenses = $stagingDir . '/system/library/licenses';
if (!is_dir($licenses) && !mkdir($licenses, 0777, true) && !is_dir($licenses)) {
	throw new RuntimeException('Не удалось создать каталог лицензий.');
}
foreach (['LICENSE', 'LICENSE.ru.txt'] as $license) {
	if (!copy($scriptDir . '/' . $license, $licenses . '/' . $license)) {
		throw new RuntimeException('Не удалось добавить ' . $license);
	}
	$copied++;
}
assertSelfContained($stagingDir);

if (!is_dir($distDir) && !mkdir($distDir, 0777, true) && !is_dir($distDir)) {
	fwrite(STDERR, "Не удалось создать dist.\n");
	exit(1);
}

if (is_file($zipPath)) {
	unlink($zipPath);
}

$entries = writeZip($stagingDir, $zipPath);

// Обязательные файлы архива. Новый файл пакета добавляйте и сюда.
$requiredFiles = [
	'install.json',
	'admin/controller/feed/yml.php',
	'admin/language/en-gb/feed/yml.php',
	'admin/language/ru-ru/feed/yml.php',
	'admin/view/template/feed/yml.twig',
	'catalog/controller/feed/yml.php',
	'catalog/model/feed/yml.php',
	'system/config/yml.php'
];

foreach (array_merge($requiredFiles, ['system/library/kit/kit.json'], $kitFiles) as $required) {
	if (!in_array($required, $entries, true)) {
		fwrite(STDERR, "В zip нет {$required}\n");
		exit(1);
	}
}

fwrite(STDOUT, 'Версия: ' . $install['version'] . PHP_EOL);
fwrite(STDOUT, 'OpenCart: от ' . $compatibility['opencart_min'] . ', проверено: ' . (implode(', ', $compatibility['opencart_tested']) ?: 'нет') . '; PHP: от ' . $compatibility['php_min'] . PHP_EOL);
fwrite(STDOUT, 'Файлов пакета: ' . $copied . PHP_EOL);
fwrite(STDOUT, 'Архив: ' . $zipPath . PHP_EOL);

/** Пакет не читает и не подключает файлы темы и других расширений. */
function assertSelfContained(string $stagingDir): void {
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stagingDir, FilesystemIterator::SKIP_DOTS));

	foreach ($iterator as $item) {
		if (!$item->isFile()) {
			continue;
		}

		$content = (string)file_get_contents($item->getPathname());

		if (preg_match('~ocn_theme_ai_simple|DIR_EXTENSION\s*\.\s*[\'"](?!ocn_yml/)[a-z]~', $content, $match)) {
			fwrite(STDERR, 'Ссылка на чужой пакет: ' . $match[0] . ' в ' . substr($item->getPathname(), strlen($stagingDir) + 1) . PHP_EOL);
			exit(1);
		}
	}
}

/**
 * Встроенная копия ocn-kit не правится вручную: каждый файл из kit.json на месте и совпадает по SHA-256
 * (переводы строк не учитываются). Обновление копии: php ocn/kit/embed.php ocn/yml/ocn_yml.ocmod.
 *
 * @return list<string>
 */
function verifyKit(string $packageRoot): array {
	$lock = json_decode(str_replace("\r\n", "\n", (string)@file_get_contents($packageRoot . '/system/library/kit/kit.json')), true);

	if (!is_array($lock) || ($lock['package'] ?? '') !== 'ocn_yml' || !is_array($lock['files'] ?? null) || !$lock['files']) {
		fwrite(STDERR, "Нет встроенной копии ocn-kit: php ocn/kit/embed.php ocn/yml/ocn_yml.ocmod\n");
		exit(1);
	}

	foreach ($lock['files'] as $relative => $hash) {
		$content = @file_get_contents($packageRoot . '/' . $relative);

		if ($content === false || !hash_equals((string)$hash, hash('sha256', str_replace("\r\n", "\n", $content)))) {
			fwrite(STDERR, "Файл ocn-kit изменён или отсутствует: {$relative}. Правьте ocn-kit и встраивайте заново.\n");
			exit(1);
		}
	}

	fwrite(STDOUT, 'ocn-kit: ' . ($lock['version'] ?? '?') . ', файлов: ' . count($lock['files']) . PHP_EOL);

	return array_keys($lock['files']);
}

function removeTree(string $dir): void {
	if (!file_exists($dir)) {
		return;
	}

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ($iterator as $item) {
		if ($item->isDir()) {
			rmdir($item->getPathname());
		} else {
			unlink($item->getPathname());
		}
	}

	rmdir($dir);
}

function copyPackage(string $packageRoot, string $stagingDir): int {
	$count = 0;
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($packageRoot, FilesystemIterator::SKIP_DOTS)
	);

	foreach ($iterator as $item) {
		if (!$item->isFile()) {
			continue;
		}

		$relative = substr(str_replace('\\', '/', $item->getPathname()), strlen(str_replace('\\', '/', rtrim($packageRoot, '/\\'))) + 1);

		foreach (explode('/', $relative) as $part) {
			if ($part === '.git' || $part === 'node_modules' || $part === 'vendor') {
				continue 2;
			}
		}

		$destination = $stagingDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
		$directory = dirname($destination);

		if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
			fwrite(STDERR, "Не удалось создать каталог.\n");
			exit(1);
		}

		if (!copy($item->getPathname(), $destination)) {
			fwrite(STDERR, "Не удалось скопировать файл.\n");
			exit(1);
		}

		$count++;
	}

	if ($count === 0) {
		fwrite(STDERR, "Пакет пуст.\n");
		exit(1);
	}

	return $count;
}

function writeZip(string $stagingDir, string $zipPath): array {
	$names = [];

	if (class_exists(ZipArchive::class)) {
		$zip = new ZipArchive();

		if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
			fwrite(STDERR, "Не удалось создать zip.\n");
			exit(1);
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($stagingDir, FilesystemIterator::SKIP_DOTS)
		);

		foreach ($iterator as $item) {
			if (!$item->isFile()) {
				continue;
			}

			$relative = substr(str_replace('\\', '/', $item->getPathname()), strlen(str_replace('\\', '/', rtrim($stagingDir, '/\\'))) + 1);

			if (!$zip->addFile($item->getPathname(), $relative)) {
				fwrite(STDERR, "Не удалось добавить файл в zip.\n");
				exit(1);
			}

			$names[] = $relative;
		}

		$zip->close();

		return $names;
	}

	$builder = new ZipBuilder();
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($stagingDir, FilesystemIterator::SKIP_DOTS)
	);

	foreach ($iterator as $item) {
		if (!$item->isFile()) {
			continue;
		}

		$relative = substr(str_replace('\\', '/', $item->getPathname()), strlen(str_replace('\\', '/', rtrim($stagingDir, '/\\'))) + 1);
		$contents = file_get_contents($item->getPathname());

		if ($contents === false) {
			fwrite(STDERR, "Не удалось прочитать файл пакета.\n");
			exit(1);
		}

		$builder->addFile($relative, $contents);
		$names[] = $relative;
	}

	$builder->save($zipPath);

	return $names;
}

final class ZipBuilder {
	/** @var list<array{name:string,method:int,crc:int,size:int,compSize:int,data:string}> */
	private array $files = [];

	public function addFile(string $name, string $contents): void {
		$name = str_replace('\\', '/', $name);
		$size = strlen($contents);
		$deflated = gzdeflate($contents, 9);

		if ($deflated === false || strlen($deflated) >= $size) {
			$method = 0;
			$stored = $contents;
		} else {
			$method = 8;
			$stored = $deflated;
		}

		$this->files[] = [
			'name'     => $name,
			'method'   => $method,
			'crc'      => crc32($contents),
			'size'     => $size,
			'compSize' => strlen($stored),
			'data'     => $stored,
		];
	}

	public function save(string $path): void {
		$now = getdate();
		$dosTime = ($now['hours'] << 11) | ($now['minutes'] << 5) | intdiv($now['seconds'], 2);
		$dosDate = (($now['year'] - 1980) << 9) | ($now['mon'] << 5) | $now['mday'];
		$local = '';
		$central = '';
		$offset = 0;

		foreach ($this->files as $file) {
			$nameLen = strlen($file['name']);
			$header = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $file['method'], $dosTime, $dosDate, $file['crc'], $file['compSize'], $file['size'], $nameLen, 0);
			$local .= $header . $file['name'] . $file['data'];
			$central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, $file['method'], $dosTime, $dosDate, $file['crc'], $file['compSize'], $file['size'], $nameLen, 0, 0, 0, 0, 0100644 << 16, $offset);
			$central .= $file['name'];
			$offset += strlen($header) + $nameLen + $file['compSize'];
		}

		$eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, count($this->files), count($this->files), strlen($central), $offset, 0);

		if (file_put_contents($path, $local . $central . $eocd) === false) {
			fwrite(STDERR, "Не удалось записать zip.\n");
			exit(1);
		}
	}
}
