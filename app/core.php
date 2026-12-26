<?php
require __DIR__.'/db.php';
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function label($v){return ucfirst(str_replace('_',' ',$v));}
function money($amount){return number_format((float)$amount, (float)$amount==floor((float)$amount)?0:2).' ETB';}
function fail($message){throw new DomainException($message);}
function input($source,$key,$max=255,$required=false){
    $value=$source[$key]??'';
    if(!is_string($value)||!preg_match('//u',$value)||str_contains($value,"\0")) fail('Invalid input.');
    $value=trim($value);
    if($required && $value==='') fail(label($key).' is required.');
    if(strlen($value)>4*$max || preg_match_all('/./us',$value)>$max) fail(label($key).' is too long.');
    return $value;
}
function post($key,$max=255,$required=true){return input($_POST,$key,$max,$required);}
function getval($key){return input($_GET,$key);}
function integer($v,$min=1,$max=2147483647){
    $n=filter_var($v,FILTER_VALIDATE_INT);
    if($n===false||$n<$min||$n>$max) fail("Enter a whole number from $min to $max.");
    return $n;
}
function decimal($value){
    if(!preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$value)) fail('Enter a valid non-negative price with up to two decimal places.');
    return $value;
}
function choice($v,$allowed){
    if(!in_array($v,$allowed,true)) fail('Invalid selection.');
    return $v;
}
function emailField(){
    $email=post('email',150);
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)) fail('Enter a valid email address.');
    return $email;
}
function newPassword(){
    $pw=$_POST['password']??'';
    if(!is_string($pw)||strlen($pw)<8||strlen($pw)>72||trim($pw)===''||str_contains($pw,"\0")) fail('Choose a password of 8 to 72 bytes.');
    return password_hash($pw,PASSWORD_DEFAULT);
}
function phoneField(){
    $tel=post('phone',30,false);
    if($tel!=='' && !preg_match('/^\+?[0-9 ()-]{7,29}$/D',$tel)) fail('Check your phone number.');
    return $tel?:null;
}
function requireRole(...$allowed){
    global $role;
    if(!in_array($role,$allowed,true)){
        http_response_code(403);
        fail('Please sign in with an authorized account.');
    }
}
function go($page,$msg=''){
    if($msg!=='') $_SESSION['flash']=$msg;
    header("Location: ?p=$page",true,303);
    exit;
}
function form($action,$id=null,$class=''){
    $upload=in_array($action,['checkout','receipt','save','book_pdf','personal_pdf','photo'])?' enctype="multipart/form-data"':'';
    echo '<form method="post"'.$upload.' class="'.h($class).'"><input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'"><input type="hidden" name="action" value="'.h($action).'">';
    if($id!==null) echo '<input type="hidden" name="id" value="'.h($id).'">';
}
function field($key,$caption,$type='text',$value='',$required=true,$attrs=''){
    $attr=$required?'required':'';
    echo '<label>'.h($caption);
    if(is_array($type)){
        echo '<select name="'.$key.'" '.$attr.'>';
        foreach($type as $k=>$name) echo '<option value="'.h($k).'" '.((string)$value===(string)$k?'selected':'').'>'.h($name).'</option>';
        echo '</select>';
    }elseif($type==='textarea'){
        echo '<textarea name="'.$key.'" '.$attr.' '.$attrs.'>'.h($value).'</textarea>';
    }else echo '<input name="'.$key.'" type="'.$type.'" value="'.h($value).'" '.$attr.' '.$attrs.'>';
    echo '</label>';
}
function options($list){return array_combine($list,array_map('label',$list));}
function basket(){
    $cart=$_SESSION['cart']??[];
    if(!$cart) return [];
    $marks=implode(',',array_fill(0,count($cart),'?'));
    $books=rows("SELECT * FROM books WHERE book_id IN ($marks) ORDER BY book_id",array_keys($cart));
    foreach($books as &$b) $b['qty']=$cart[$b['book_id']];
    return $books;
}
const ORDER_STEPS=['pending'=>['confirmed','cancelled'],'confirmed'=>['completed','cancelled'],'completed'=>[],'cancelled'=>[]];
function checkout($userId,$cart,$note,$quoted,$receipt){
    if(!$cart) fail('Your bag is empty.');
    ksort($cart,SORT_NUMERIC);
    return transaction(function() use($userId,$cart,$note,$quoted,$receipt){
        query('INSERT INTO orders(customer_id,customer_note) VALUES(?,?)',[$userId,$note]);
        $id=db()->lastInsertId();
        $totalCents=0;
        foreach($cart as $bookId=>$qty){
            integer($qty);
            $book=one('SELECT title,price,quantity_in_stock FROM books WHERE book_id=? FOR UPDATE',[$bookId]);
            if(!$book) fail('A book was removed. Update your bag.');
            if($book['quantity_in_stock']<$qty) fail('Insufficient stock for '.$book['title'].'. Update your bag.');
            if(($quoted[$bookId]??null)!==$book['price']) fail('Prices have changed. Please review your bag again.');
            $cents=(int)str_replace('.','',$book['price']);
            if($cents && $qty>intdiv(9999999999-$totalCents,$cents)) fail('Order total exceeds the limit. Please reduce the quantity.');
            $totalCents+=$qty*$cents;
            query('INSERT INTO order_items(order_id,book_id,quantity,unit_price,line_total) VALUES(?,?,?,?,CAST(? AS DECIMAL(10,2))*?)',
                [$id,$bookId,$qty,$book['price'],$book['price'],$qty]);
            query('UPDATE books SET quantity_in_stock=quantity_in_stock-? WHERE book_id=?',[$qty,$bookId]);
        }
        query('UPDATE orders SET total_amount=(SELECT SUM(line_total) FROM order_items WHERE order_id=?) WHERE order_id=?',[$id,$id]);
        saveReceipt($id,$receipt);
        return $id;
    });
}
function processOrder($id,$status,$uid,$version){
    transaction(function() use($id,$status,$uid,$version){
        $order=one('SELECT order_status FROM orders WHERE order_id=? FOR UPDATE',[$id]);
        if($order && $order['order_status']==='pending' && in_array($status,['confirmed','declined'])){
            $file=receiptFile($id);
            if(!is_file($file) || !hash_equals(hash_file('sha256',$file),$version)){
                fail('Please review the current receipt before making a decision.');
            }
            if($status==='declined'){
                if(!rename($file,$file.'.declined')) fail('Unable to decline this receipt.');
                query('UPDATE orders SET processed_by=? WHERE order_id=?',[$uid,$id]);
                return;
            }
        }
        if(!$order||!in_array($status,ORDER_STEPS[$order['order_status']],true)) fail('This order cannot be changed to that status.');
        if($status==='cancelled'){
            foreach(rows('SELECT * FROM order_items WHERE order_id=? ORDER BY book_id',[$id]) as $item)
                query('UPDATE books SET quantity_in_stock=quantity_in_stock+? WHERE book_id=?',[$item['quantity'],$item['book_id']]);
        }
        query('UPDATE orders SET order_status=?, processed_by=? WHERE order_id=?',[$status,$uid,$id]);
    });
}
