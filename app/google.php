<?php
// Google Identity Services uses a public client ID. No OAuth client secret is needed.
function googleClientId(){
    return getenv('GOOGLE_CLIENT_ID') ?: '939060535468-he533l5sgmevk5rjbp9biin60n10ols9.apps.googleusercontent.com';
}

function googleButton($next){
    $_SESSION['google_nonce']??=bin2hex(random_bytes(24));
    form('google',null,'googleForm');
    ?>
    <input type="hidden" name="next" value="<?=h($next)?>">
    <input type="hidden" name="credential">
    <div id="googleButton" data-client="<?=h(googleClientId())?>" data-nonce="<?=h($_SESSION['google_nonce'])?>">
        <small>Connecting to Google…</small>
    </div>
    </form>
    <script defer src="https://accounts.google.com/gsi/client?hl=en"></script>
    <?php
}

function googleCertificates(){
    $curl=curl_init('https://www.googleapis.com/oauth2/v1/certs');
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>12]);
    $certs=json_decode((string)curl_exec($curl),true);
    if(!$certs) fail('Google is unavailable right now. Try again or sign in with your password.');
    return $certs;
}

function decodeTokenPart($part){
    return base64_decode(strtr($part,'-_','+/'),true);
}

function verifyGoogleToken($token,$nonce,$certificates=null){
    $parts=explode('.',$token);
    if(count($parts)!==3 || !$nonce) fail('Invalid Google sign-in. Try again.');
    [$header,$payload,$signature]=$parts;
    $meta=json_decode((string)decodeTokenPart($header),true);
    if(($meta['alg']??'')!=='RS256' || !is_string($meta['kid']??null)) fail('Invalid Google token.');
    $cert=($certificates??googleCertificates())[$meta['kid']]??null;
    if(!$cert || openssl_verify("$header.$payload",decodeTokenPart($signature),$cert,OPENSSL_ALGO_SHA256)!==1){
        fail('Invalid Google signature.');
    }
    $claims=json_decode((string)decodeTokenPart($payload),true);
    if(($claims['aud']??'')!==googleClientId()
        || !in_array($claims['iss']??'',['https://accounts.google.com','accounts.google.com'],true)
        || ($claims['exp']??0)<=time() || ($claims['iat']??0)>time()+60
        || !hash_equals($nonce,$claims['nonce']??'') || empty($claims['sub'])
        || ($claims['email_verified']??false)!==true
        || !filter_var($claims['email']??'',FILTER_VALIDATE_EMAIL) || strlen($claims['email'])>150){
        fail('Google could not verify this sign-in. Please try again.');
    }
    return $claims;
}

function googleLogin(){
    $nonce=$_SESSION['google_nonce']??'';
    unset($_SESSION['google_nonce']);
    $claims=verifyGoogleToken(post('credential',10000),$nonce);
    $email=$claims['email'];
    $next=post('next',50,false);
    $link=privateFile('google-'.hash('sha256',$claims['sub']));
    if(is_file($link)){
        $account=one("SELECT * FROM users WHERE user_id=? AND role='customer' AND email=?",[file_get_contents($link),$email]);
        if(!$account) fail('This Google link has changed. Contact the bookstore.');
        saveGooglePhoto($account['user_id'],googlePhoto($claims));
        signIn($account,$next,true);
    }

    $account=one('SELECT * FROM users WHERE email=?',[$email]);
    if($account){
        if($account['role']!=='customer') fail('Staff and administrators must sign in with a password.');
        // Never link an existing account solely by matching its email address.
        $_SESSION['link_google']=['file'=>$link,'picture'=>googlePhoto($claims),'id'=>$account['user_id'],'expires'=>time()+300];
        go('login&next='.rawurlencode($next),'Sign in with your existing password within five minutes to link this Google account.');
    }

    preg_match('/^.{1,120}/us',$claims['name']??$email,$name);
    transaction(function() use($name,$email,$link){
        query('INSERT INTO users(full_name,email,password_hash) VALUES(?,?,?)',
            [$name[0]??'Reader',$email,password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)]);
        if(file_put_contents($link,db()->lastInsertId(),LOCK_EX)===false) fail('Could not save Google sign-in.');
    });
    $account=one('SELECT * FROM users WHERE email=?',[$email]);
    saveGooglePhoto($account['user_id'],googlePhoto($claims));
    signIn($account,$next,true);
}
