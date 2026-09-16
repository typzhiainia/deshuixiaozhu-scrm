<?php
/**
 * 错误页
 *
 * @var int $code
 * @var string $title
 * @var string $message
 */
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <link rel="stylesheet" href="<?= e(url('ui-kit/css/tokens.css', ['v' => @filemtime(BASE_PATH . '/public/ui-kit/css/tokens.css') ?: 1])) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body>
<div class="auth-wrap">
    <div class="auth-card" style="text-align:center">
        <div style="font-size:44px;font-weight:700;color:#cbd5e1;letter-spacing:-2px"><?= e($code) ?></div>
        <h1 style="font-size:17px;margin:6px 0 10px"><?= e($title) ?></h1>
        <p class="text-soft" style="margin:0 0 22px"><?= $message ?></p>
        <div class="flex" style="justify-content:center">
            <a class="btn" href="javascript:history.back()">返回上一页</a>
            <a class="btn btn-primary" href="<?= e(url('/')) ?>">回到工作台</a>
        </div>
    </div>
</div>
</body>
</html>
