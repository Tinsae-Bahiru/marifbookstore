<?php
// Exercise signature and claim checks offline with a temporary test key.
if(PHP_SAPI!=='cli') exit;
require __DIR__.'/../app/core.php';
require __DIR__.'/../app/google.php';
require __DIR__.'/../app/profile.php';

$key=openssl_pkey_new(['private_key_bits'=>2048]);
$public=['test-key'=>openssl_pkey_get_details($key)['key']];
$claims=[
    'aud'=>googleClientId(),'iss'=>'https://accounts.google.com','exp'=>time()+120,
    'iat'=>time(),'nonce'=>'one-use','email_verified'=>true,'sub'=>'example',
    'email'=>'reader@example.test','picture'=>'https://lh3.googleusercontent.com/a/test-photo'
];
function encoded($part){
    return rtrim(strtr(base64_encode($part),'+/','-_'),'=');
}
function signedExample($key,$claims){
    $header=encoded(json_encode(['alg'=>'RS256','kid'=>'test-key']));
    $message=$header.'.'.encoded(json_encode($claims));
    openssl_sign($message,$signature,$key,OPENSSL_ALGO_SHA256);
    return $message.'.'.encoded($signature);
}
$valid=signedExample($key,$claims);
$verified=verifyGoogleToken($valid,'one-use',$public);
if(googlePhoto($verified)!==$claims['picture'] || googlePhoto([])!=='' || googlePhoto(['picture'=>'https://other.example/'])!==''){
    throw new Exception('Unexpected profile photo.');
}
if($verified!==$claims) throw new Exception('Unexpected token claims.');
foreach([['nonce'=>'other'],['aud'=>'other'],['exp'=>time()-10],['iss'=>'other'],['email_verified'=>false],['sub'=>'']] as $bad){
    try{
        verifyGoogleToken(signedExample($key,$bad+$claims),'one-use',$public);
        throw new Exception('Expected invalid claims to be rejected.');
    }catch(DomainException $e){}
}
try{
    verifyGoogleToken($valid,'one-use',['test-key'=>openssl_pkey_get_details(openssl_pkey_new())['key']]);
    throw new Exception('Expected mismatched signature to be rejected.');
}catch(DomainException $e){}
echo "Passed offline signature, nonce, issuer, audience, expiry, subject and verified email checks.\n";
