<?php
// Keep uploads, saved titles and Google account links outside public/.
function privateFile($name){
    $dir=getenv('MARUF_FILES') ?: __DIR__.'/../private';
    if(!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) fail('Private storage is unavailable.');
    return $dir.'/'.$name;
}

function wishlist(){
    global $uid,$role;
    if($role!=='customer') return [];
    $file=privateFile("wishlist-$uid.json");
    return is_file($file) ? json_decode(file_get_contents($file),true) : [];
}

function toggleWish($id){
    global $uid;
    requireRole('customer');
    if(!one('SELECT book_id FROM books WHERE book_id=?',[$id])) fail('Book no longer available.');
    $saved=wishlist();
    if(in_array($id,$saved,true)) $saved=array_diff($saved,[$id]);
    else $saved[]=$id;
    if(file_put_contents(privateFile("wishlist-$uid.json"),json_encode(array_values($saved)),LOCK_EX)===false){
        fail('Unable to save your wishlist.');
    }
}

function wishButton($id,$saved){
    global $role;
    if($role==='guest'){
        echo '<a class="heart" aria-label="Sign in to save this book" href="?p=login&next=wish%26id%3D'.$id.'">'.icon('heart').'</a>';
    }elseif($role==='customer'){
        form('wish',$id,'wish');
        $active=in_array($id,$saved,true);
        echo '<button class="heart" aria-pressed="'.($active?'true':'false').'" aria-label="'.($active?'Remove from wishlist':'Save to wishlist').'">'.icon('heart').'</button></form>';
    }
}

function wishlistPage(){
    requireRole('customer');
    $ids=wishlist();
    $list=array_filter(books(),fn($b)=>in_array($b['book_id'],$ids,true));
    echo '<h1>My wishlist</h1>';
    if($list) cards($list);
    else echo '<p>Tap the heart on a book to save it here.</p><a class="btn" href="?p=catalogue">Explore the store</a>';
}

function paymentInput(){
    echo '<label>Payment receipt<input type="file" required name="receipt" accept="image/jpeg,image/png"></label>
        <small>Upload a JPG or PNG up to 2 MB. Hide unrelated personal details.</small>';
}

function uploadedReceipt(){
    $file=$_FILES['receipt']??[];
    if(($file['error']??1)!==UPLOAD_ERR_OK || $file['size']>2097152 || !is_uploaded_file($file['tmp_name'])){
        fail('Upload a payment receipt up to 2 MB.');
    }
    $info=@getimagesize($file['tmp_name']);
    if(!$info || !in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG],true) || $info[0]*$info[1]>24000000){
        fail('Choose a valid JPG or PNG receipt.');
    }
    return $file['tmp_name'];
}

function receiptFile($id){
    return privateFile("receipt-$id");
}

function saveReceipt($id,$tmp){
    if(!move_uploaded_file($tmp,receiptFile($id))) fail('The receipt could not be saved.');
}

function showReceipt(){
    global $role,$uid;
    requireRole('customer','staff','admin');
    $id=integer(getval('id'));
    $order=one('SELECT customer_id FROM orders WHERE order_id=?',[$id]);
    if(!$order || ($role==='customer' && $uid!==(int)$order['customer_id'])){
        http_response_code(403);
        fail('You cannot view this receipt.');
    }
    $file=receiptFile($id);
    if(!is_file($file)) fail('Receipt not available.');
    header('Cache-Control: private, no-store');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Content-Type: '.getimagesize($file)['mime']);
    readfile($file);
    exit;
}

function resubmitReceipt($id){
    global $uid;
    requireRole('customer');
    $tmp=uploadedReceipt();
    transaction(function() use($id,$uid,$tmp){
        $order=one('SELECT * FROM orders WHERE order_id=? AND customer_id=? FOR UPDATE',[$id,$uid]);
        if(!$order || $order['order_status']!=='pending' || is_file(receiptFile($id))){
            fail('This order is not accepting receipts.');
        }
        saveReceipt($id,$tmp);
        query('UPDATE orders SET processed_by=NULL WHERE order_id=?',[$id]);
    });
}

function paymentPanel($order,$customer){
    $id=$order['order_id'];
    $status=$order['order_status'];
    $hasReceipt=is_file(receiptFile($id));
    if($hasReceipt){
        echo '<a target="_blank" rel="noopener" href="?p=receipt&id='.$id.'">View payment receipt ↗</a>';
        if($status==='pending') echo '<p>Awaiting payment review</p>';
        if(in_array($status,['confirmed','completed'])) echo '<p>Payment approved</p>';
    }elseif($status==='pending'){
        echo '<p>'.($order['processed_by']?'Receipt declined. A new receipt is needed.':'Waiting for a payment receipt.').'</p>';
        if($customer){
            form('receipt',$id,'stack');
            paymentInput();
            echo '<button>Send receipt</button></form>';
        }
    }
    if($customer) return;
    if($order['processor']) echo '<p>Processed by '.h($order['processor']).'</p>';
    form('order_status',$id,'row');
    if($status==='pending' && $hasReceipt){
        echo '<input type="hidden" name="version" value="'.hash_file('sha256',receiptFile($id)).'">
            <button name="status" value="confirmed">Approve payment</button>
            <button class="outline" name="status" value="declined">Decline receipt</button>';
    }
    if($status==='confirmed') echo '<button name="status" value="completed">Complete order</button>';
    if(in_array($status,['pending','confirmed'])) echo '<button class="outline" name="status" value="cancelled">Cancel order</button>';
    echo '</form>';
}
