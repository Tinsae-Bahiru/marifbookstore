<?php
declare(strict_types=1);
ini_set('display_errors','0');
ini_set('session.use_strict_mode','1');
session_name('maruf_session');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off']);
session_start();
$loginStyle=in_array($_GET['p']??'',['login','register'],true) ? "'unsafe-inline'" : "";
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://accounts.google.com/gsi/client; frame-src https://accounts.google.com/gsi/; style-src 'self' $loginStyle https://accounts.google.com/gsi/style; connect-src 'self' https://accounts.google.com/gsi/; img-src 'self' https: data: blob:; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
foreach(['core','manage','actions','catalogue','pages','dashboard','google','storage','navigation','library','profile','insights'] as $file) require __DIR__."/../app/$file.php";
$_SESSION['csrf']??=bin2hex(random_bytes(32));
$flash=$_SESSION['flash']??'';
unset($_SESSION['flash']);
$user=null;
$role='guest';
$page='home';
$error='';
function problem(Throwable $e){
    if($e instanceof DomainException) return $e->getMessage();
    if($e instanceof PDOException && $e->getCode()==='23000'){
        return match($e->errorInfo[1]??0){
            1062=>'That email, category or recommendation already exists.',
            1451=>'This record is in use and cannot be deleted.',
            default=>'Check the selected records and try again.'
        };
    }
    error_log((string)$e);
    http_response_code(500);
    return 'Unable to complete this operation. Check the database setup or try again.';
}
try{
    $page=getval('p')?:'home';
    $user=isset($_SESSION['uid'])?one('SELECT user_id,full_name,email,phone,role FROM users WHERE user_id=?',[$_SESSION['uid']]):null;
    $uid=(int)($user['user_id']??0);
    $role=$user['role']??'guest';
    if($_SERVER['REQUEST_METHOD']==='POST' && empty($_POST)) fail('Upload too large. Choose a smaller file.');
    if($_SERVER['REQUEST_METHOD']==='POST') handlePost();
    elseif($page==='download') downloadBook();
    elseif($page==='avatar') serveAvatar();
    elseif($page==='receipt') showReceipt();
    elseif($page==='wishlist' && $role==='guest') go('login&next=wishlist');
    elseif(in_array($page,['login','register'],true) && $role!=='guest') go('dashboard');
}catch(Throwable $e){$error=problem($e);}
ob_start();
try{
    match($page){
        'pdf'=>pdfPage(),'download','avatar','receipt'=>null,
        'home'=>home(),'categories'=>categoriesPage(),'wishlist'=>wishlistPage(),'about'=>aboutPage(),'catalogue'=>catalogue(),'book'=>detail(),'request'=>requestBook(),'bag'=>bagPage(),
        'login','register'=>authPage(),'contact'=>contact(),'dashboard'=>dashboard(),'manage'=>manage(),
        default=>fail('Page not found.')
    };
}catch(Throwable $e){$error=problem($e);}
$content=ob_get_clean();
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<script src="assets/theme.js"></script>
<title><?=h(label($page))?> · Maruf Bookstore</title>
<link rel="stylesheet" href="assets/style.css?v=<?=filemtime(__DIR__.'/assets/style.css')?>">
<script defer src="assets/app.js?v=<?=filemtime(__DIR__.'/assets/app.js')?>"></script>
</head>
<?php $internal=in_array($role,['admin','staff']); ?>
<body class="<?= $internal?'internal':'shop' ?>">
<?php headerView(); ?>
<main class="wrap">
<?php if($error||$flash): ?><div role="alert" class="alert <?=$error?'issue':''?>"><?=h($error?:$flash)?></div><?php endif ?>
<?=$content?>
</main>
<?php if(!$internal): ?>
<footer><div class="wrap row"><?php logo() ?><a href="?p=about">About us</a><a href="?p=contact">Contact</a><a href="?p=request">Request a book</a><small>© <?=date('Y')?> Maruf Bookstore · Ethiopia</small></div></footer>
<?php endif ?>
</body></html>
