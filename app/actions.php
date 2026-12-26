<?php
function handlePost(){
    global $uid,$role;
    if(!hash_equals($_SESSION['csrf'],post('csrf'))) fail('This form expired. Refresh and try again.');
    $action=post('action');
    switch($action){
        case 'register':
        case 'login':
            requireRole('guest');
            $email=emailField();
            if($action==='register'){
                query('INSERT INTO users(full_name,email,phone,password_hash) VALUES(?,?,?,?)',[post('full_name',120),$email,phoneField(),newPassword()]);
            }
            $guard=privateFile('login-'.hash('sha256',strtolower($email).'|'.($_SERVER['REMOTE_ADDR']??'')));
            if($action==='login') countLoginAttempt($guard);
            $account=one('SELECT * FROM users WHERE email=?',[$email]);
            $pw=$_POST['password']??null;
            if(!$account||!is_string($pw)||strlen($pw)>72||!password_verify($pw,$account['password_hash'])) fail('Incorrect email or password.');
            if(is_file($guard)) unlink($guard);
            $link=$_SESSION['link_google']??null;
            if($link && $link['expires']>=time() && $account['role']==='customer' && $account['user_id']===$link['id']){
                saveGooglePhoto($account['user_id'],$link['picture']??'');
                if(file_put_contents($link['file'],$account['user_id'],LOCK_EX)===false) fail('Could not save Google sign-in.');
            }
            signIn($account,post('next',50,false));
        case 'google':
            requireRole('guest');
            googleLogin();
            break;
        case 'photo':
            updatePhoto();
            break;
        case 'personal_pdf':
            addPersonalBook();
            break;
        case 'remove_personal':
            removePersonalBook();
            break;
        case 'book_pdf':
            requireRole('admin');
            $id=integer(post('id'));
            if(!one('SELECT book_id FROM books WHERE book_id=?',[$id])) fail('Unknown book.');
            storePdf(checkPdf(),bookFile($id));
            go('manage&t=books','PDF available to all approved buyers.');
        case 'profile':
            requireRole('customer','admin','staff');
            query('UPDATE users SET full_name=?,phone=? WHERE user_id=?',[post('full_name',120),phoneField(),$uid]);
            go('dashboard&tab=profile','Profile saved.');
        case 'password':
            requireRole('customer','admin','staff');
            $current=one('SELECT password_hash FROM users WHERE user_id=?',[$uid]);
            if(!is_string($_POST['current_password']??null) || !password_verify($_POST['current_password'],$current['password_hash'])) fail('Incorrect current password.');
            query('UPDATE users SET password_hash=? WHERE user_id=?',[newPassword(),$uid]);
            session_regenerate_id(true);
            go('dashboard&tab=profile','Password updated.');
        case 'wish':
            toggleWish(integer(post('id')));
            if(($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='fetch'){
                header('Content-Type: application/json');
                echo json_encode(wishlist());
                exit;
            }
            go('wishlist');
        case 'receipt':
            resubmitReceipt(integer(post('id')));
            go('dashboard&tab=orders','Receipt submitted for review.');
        case 'logout':
            $_SESSION=[];
            session_regenerate_id(true);
            go('home','You have signed out.');
        case 'add':
            requireRole('customer','guest');
            $id=integer(post('id'));
            $book=one('SELECT * FROM books WHERE book_id=?',[$id]);
            $qty=($_SESSION['cart'][$id]??0)+integer(post('quantity'));
            if(!$book||$qty>$book['quantity_in_stock']) fail('There are not enough copies for that quantity.');
            $_SESSION['cart'][$id]=$qty;
            if($role==='guest') go('login&next=bag','Your book is saved. Sign in to continue.');
            go('bag','Added to your bag.');
        case 'update_bag':
            requireRole('customer','guest');
            $cart=[];
            foreach($_SESSION['cart']??[] as $id=>$old){
                if(($_POST['remove']??'')===(string)$id) continue;
                $qty=integer($_POST['quantity'][$id]??null,0);
                if($qty && one('SELECT book_id FROM books WHERE book_id=?',[$id])) $cart[$id]=$qty;
            }
            $_SESSION['cart']=$cart;
            go('bag','Bag updated.');
        case 'checkout':
            requireRole('customer');
            $cart=$_SESSION['cart']??[];
            if(!is_array($_POST['quoted']??null) || post('revision')!==hash('sha256',serialize($cart))) fail('Your bag changed. Check the quantities and submit again.');
            $id=checkout($uid,$cart,post('customer_note',1500,false),$_POST['quoted'],uploadedReceipt());
            unset($_SESSION['cart']);
            go('dashboard',"Order #$id received. Your payment receipt is awaiting review.");
        case 'review':
            requireRole('customer');
            $id=integer(post('id'));
            query('INSERT INTO reviews(book_id,customer_id,rating,review_text) VALUES(?,?,?,?)',[$id,$uid,integer(post('rating'),1,5),post('review_text',3000)]);
            go("book&id=$id",'Thanks! Your review is awaiting approval.');
        case 'request':
            requireRole('customer');
            query('INSERT INTO book_requests(customer_id,requested_title,requested_author,additional_details) VALUES(?,?,?,?)',
                [$uid,post('requested_title'),post('requested_author',150,false),post('additional_details',3000,false)]);
            go('dashboard&tab=requests','Request received. We will get in touch about this title.');
        case 'order_status':
            requireRole('staff','admin');
            processOrder(integer(post('id')),post('status'),$uid,post('version',64,false));
            go('dashboard&tab=orders','Order updated.');
        case 'request_status':
            requireRole('staff','admin');
            query('UPDATE book_requests SET request_status=? WHERE request_id=?',[choice(post('status'),['new','in_progress','fulfilled','closed']),integer(post('id'))]);
            go('dashboard&tab=requests','Request updated.');
        case 'moderate':
            requireRole('admin');
            $id=integer(post('id'));
            $status=choice(post('status'),['approved','rejected','delete']);
            if($status==='delete') query('DELETE FROM reviews WHERE review_id=?',[$id]);
            else query('UPDATE reviews SET review_status=? WHERE review_id=?',[$status,$id]);
            go('dashboard&tab=reviews','Review updated.');
        case 'save':
        case 'delete':
            editorAction($action);
        default: fail('Unknown action.');
    }
}
function signIn($account,$next,$google=false){
    session_regenerate_id(true);
    $cart=$account['role']==='customer'?($_SESSION['cart']??[]):[];
    $_SESSION=['google_login'=>$google,'uid'=>$account['user_id'],'cart'=>$cart,'csrf'=>bin2hex(random_bytes(32))];
    if($account['role']==='customer' && preg_match('/^wish&id=([0-9]+)$/D',$next,$m)){
        $GLOBALS['uid']=(int)$account['user_id'];
        $GLOBALS['role']='customer';
        $id=integer($m[1]);
        if(!in_array($id,wishlist(),true)) toggleWish($id);
        go('wishlist');
    }
    if($account['role']==='customer' && preg_match('/^(request|bag|wishlist|book&id=\d+)$/D',$next)) go($next);
    go($cart?'bag':'dashboard','Welcome, '.$account['full_name'].'!');
}
// Five tries without success pause sign-in for that email and address for 15 minutes.
function countLoginAttempt($file){
    $handle=fopen($file,'c+');
    if(!$handle || !flock($handle,LOCK_EX)) fail('Sign-in is unavailable. Try again.');
    $tries=array_values(array_filter(json_decode(stream_get_contents($handle),true)?:[],fn($t)=>$t>time()-900));
    $allowed=count($tries)<5;
    if($allowed){
        $tries[]=time();
        ftruncate($handle,0);
        rewind($handle);
        fwrite($handle,json_encode($tries));
    }
    fclose($handle);
    if(!$allowed) fail('Too many wrong passwords. Try again in 15 minutes.');
}
