<?php
/**
 * 手机号段归属地数据生成脚本
 *
 * 用法：
 *   php bin/build-phone-data.php                      # 下载公开号段数据后重新生成
 *   php bin/build-phone-data.php /path/phones.txt     # 使用本地数据源
 *
 * 数据来源：https://github.com/vla/ChinaMobilePhoneRegion （MIT License）
 * 源文件格式（每行）：
 *   前7位|省份|城市|运营商|区号|邮编|行政区划代码
 *   例：1300000|山东|济南|中国联通|0531|250000|370100
 *
 * 生成物（均提交进仓库，运行时只读）：
 *   data/phone_codes.php   省份 / 城市 / 运营商字典，可读可校对
 *   data/phone_area.dat    号段归属地索引，定长记录，供二分查找
 *
 * 号段数据是「前 7 位 => 省份+城市」的映射，共 40 余万条。直接落库体积过大，
 * 这里做了两件事压缩：
 *   1. 游程编码（RLE）：相邻号段归属地相同的合并为一条游程，压缩到约 1/4；
 *   2. 定长记录：省份 / 城市 / 运营商被抽到字典里，记录内只存字典下标。
 * 最终索引文件约 1.5MB，查找时按记录号二分定位，无需整表载入内存。
 */

if (PHP_SAPI !== 'cli') {
    exit("该脚本仅支持命令行运行\n");
}

const PHONE_SOURCE_URL = 'https://raw.githubusercontent.com/vla/ChinaMobilePhoneRegion/master/data/phones.txt';
/** 单条游程记录的宽度：7 位号段 + 2 位省份下标 + 3 位城市下标 + 1 位运营商下标 + 换行 */
const RECORD_WIDTH = 14;

$root   = dirname(__DIR__);
$source = $argv[1] ?? PHONE_SOURCE_URL;

echo "==> 数据源：{$source}\n";
$local = fetchSource($source, $root);
echo "==> 开始解析号段数据…\n";

$provinces = [];   // 省份名 => 下标
$cities    = [];   // "省份|城市" => ['idx'=>n, 'area'=>区号, 'zip'=>邮编]
$carriers  = [];   // 运营商名 => 下标
$cityMeta  = [];   // 下标 => [省份下标, 城市名, 区号, 邮编]
$runs      = [];   // [起始号段, 省份下标, 城市下标, 运营商下标]

$prev   = null;
$total  = 0;
$last   = 0;

$fh = fopen($local, 'r');
if ($fh === false) {
    exit("无法读取数据源：{$local}\n");
}

while (($line = fgets($fh)) !== false) {
    $line = rtrim($line, "\r\n");
    if ($line === '') {
        continue;
    }
    $parts = explode('|', $line);
    if (count($parts) < 4) {
        continue;
    }
    $prefix = trim($parts[0]);
    // 只接受 7 位数字号段（1 开头的 11 位手机号的前 7 位）
    if (strlen($prefix) !== 7 || !ctype_digit($prefix) || $prefix[0] !== '1') {
        continue;
    }

    $prefixInt = (int) $prefix;
    if ($prefixInt < $last) {
        fclose($fh);
        exit("数据源未按号段升序排列（在 {$prefix} 处回退），请先排序后再生成。\n");
    }
    $last = $prefixInt;
    $total++;

    $provName    = trim($parts[1]);
    $cityName    = trim($parts[2]);
    $carrierName = trim($parts[3]);
    $areaCode    = trim($parts[4] ?? '');
    $zipCode     = trim($parts[5] ?? '');

    if ($provName === '' || $cityName === '') {
        continue;
    }

    if (!isset($provinces[$provName])) {
        $provinces[$provName] = count($provinces);
    }
    $cityKey = $provName . '|' . $cityName;
    if (!isset($cities[$cityKey])) {
        $idx = count($cityMeta);
        $cities[$cityKey] = $idx;
        $cityMeta[$idx] = [$provinces[$provName], $cityName, $areaCode, $zipCode];
    }
    if (!isset($carriers[$carrierName])) {
        $carriers[$carrierName] = count($carriers);
    }

    $provIdx    = $provinces[$provName];
    $cityIdx    = $cities[$cityKey];
    $carrierIdx = $carriers[$carrierName];

    // 游程编码：归属地 + 运营商都没变就并入上一条游程
    if ($prev === [$provIdx, $cityIdx, $carrierIdx]) {
        continue;
    }
    $prev   = [$provIdx, $cityIdx, $carrierIdx];
    $runs[] = [$prefixInt, $provIdx, $cityIdx, $carrierIdx];
}
fclose($fh);

if (!$runs) {
    exit("未解析到任何有效号段，请检查数据源格式。\n");
}
if (count($provinces) > 256 || count($cityMeta) > 4096 || count($carriers) > 16) {
    exit('字典规模超出下标位宽，需要调整 RECORD_WIDTH 的字段划分。' . "\n");
}

echo sprintf("    号段总数 %s 条，压缩为 %d 条游程（平均每条覆盖 %.2f 个号段）\n",
    number_format($total), count($runs), $total / count($runs));

// ---------------------------------------------------------------- 写字典
$dictFile = $root . '/data/phone_codes.php';
$php = "<?php\n";
$php .= "/**\n";
$php .= " * 手机号段归属地字典\n";
$php .= " *\n";
$php .= " * 本文件由 bin/build-phone-data.php 自动生成，请勿手工修改。\n";
$php .= " * 数据来源：" . PHONE_SOURCE_URL . "（MIT License）\n";
$php .= " * 生成时间：" . date('Y-m-d') . "\n";
$php .= " */\n";
$php .= "return [\n";

$php .= "    // 运营商字典\n";
$php .= "    'carriers' => [\n";
foreach (array_keys($carriers) as $name) {
    $php .= "        " . phpString($name) . ",\n";
}
$php .= "    ],\n\n";

$php .= "    // 省份字典\n";
$php .= "    'provinces' => [\n";
foreach (array_keys($provinces) as $name) {
    $php .= "        " . phpString($name) . ",\n";
}
$php .= "    ],\n\n";

$php .= "    // 城市字典：[省份下标, 城市名, 区号, 邮编]\n";
$php .= "    'cities' => [\n";
foreach ($cityMeta as $meta) {
    $php .= "        [" . $meta[0] . ", " . phpString($meta[1]) . ", "
        . phpString($meta[2]) . ", " . phpString($meta[3]) . "],\n";
}
$php .= "    ],\n";
$php .= "];\n";

writeFile($dictFile, $php);
echo "==> 已生成字典 " . relative($root, $dictFile) . "（" . count($provinces) . " 省 / "
    . count($cityMeta) . " 市 / " . count($carriers) . " 运营商）\n";

// ---------------------------------------------------------------- 写索引
$datFile = $root . '/data/phone_area.dat';
$out = fopen($datFile, 'w');
if ($out === false) {
    exit("无法写入索引文件：{$datFile}\n");
}
foreach ($runs as [$prefix, $provIdx, $cityIdx, $carrierIdx]) {
    fwrite($out, sprintf("%07d%02x%03x%01x\n", $prefix, $provIdx, $cityIdx, $carrierIdx));
}
fclose($out);

echo "==> 已生成索引 " . relative($root, $datFile) . "（"
    . number_format(filesize($datFile) / 1024, 0) . " KB，"
    . number_format(count($runs)) . " 条游程，每条 " . RECORD_WIDTH . " 字节）\n";
echo "完成。\n";

// ---------------------------------------------------------------- 内部函数

/**
 * 读取数据源：本地路径直接使用，URL 则下载到临时文件
 */
function fetchSource(string $source, string $root): string
{
    if (is_file($source)) {
        return $source;
    }
    if (!preg_match('#^https?://#i', $source)) {
        exit("数据源不存在：{$source}\n");
    }

    $tmp = $root . '/storage/phones.source.txt';
    if (!is_dir(dirname($tmp))) {
        @mkdir(dirname($tmp), 0775, true);
    }

    echo "    正在下载（约 24MB，首次较慢）…\n";
    $in = @fopen($source, 'r');
    if ($in === false) {
        exit("下载失败，请检查网络，或手动下载后传入本地路径。\n");
    }
    $out = fopen($tmp, 'w');
    stream_copy_to_stream($in, $out);
    fclose($in);
    fclose($out);

    return $tmp;
}

function writeFile(string $path, string $content): void
{
    if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0775, true)) {
        exit("无法创建目录：" . dirname($path) . "\n");
    }
    if (file_put_contents($path, $content) === false) {
        exit("无法写入文件：{$path}\n");
    }
}

function phpString(string $value): string
{
    return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $value) . "'";
}

function relative(string $root, string $path): string
{
    return ltrim(str_replace($root, '', $path), '/');
}
