<?php
function bannerBooks(){
    $books=books('featured',false,3);
    return count($books)<3?books('',false,3):$books;
}
function home(){
    $display=bannerBooks();
    ?>
    <section class="hero">
        <div class="heroCopy">
            <h1>Stories that<br><em>stay with you.</em></h1>
            <a class="btn" href="?p=catalogue">Browse catalogue <?=icon('right')?></a>
        </div>
        <div class="heroBooks">
            <?php foreach($display as $b): ?>
                <a href="?p=book&id=<?=$b['book_id']?>"><?=cover($b)?></a>
            <?php endforeach ?>
        </div>
    </section>
    <?php
    $shelf=choice(getval('shelf')?:'featured',array_keys(SHELVES));
    echo '<div class="sectionHead" id="explore"><h2>'.SHELVES[$shelf].'</h2><a href="?p=catalogue">View all '.icon('right').'</a></div><nav class="tabs shelves">';
    foreach(SHELVES as $key=>$label){
        echo '<a href="?p=home&shelf='.$key.'#explore" class="'.($key===$shelf?'active':'').'">'.($key==='featured'?'Featured':$label).'</a>';
    }
    echo '</nav><div id="collection">';
    cards(books($shelf,false,10));
    echo '</div>';
    announcements();
}
function categoriesPage(){
    echo '<h1>Categories</h1><div class="categoryList">';
    foreach(rows('SELECT c.category_id,category_name,COUNT(b.book_id) AS titles FROM categories c LEFT JOIN books b USING(category_id) GROUP BY c.category_id,category_name ORDER BY category_name') as $c){
        echo '<a href="?p=catalogue&category='.$c['category_id'].'">'.h($c['category_name']).'<small>'.$c['titles'].' books</small>'.icon('right').'</a>';
    }
    echo '</div>';
}
function aboutPage(){
    echo '<div class="split"><img src="assets/shelves.jpg" alt="Bookshop shelves"><section><h1>Maruf Bookstore</h1><p>Our shelves bring together Ethiopian literature, international fiction, memoir and more. Browse the store, read customer reviews or ask our team to find a book.</p><a href="?p=contact">Get in touch →</a></section></div>';
}
function announcements(){
    $list=rows('SELECT * FROM announcements WHERE is_published=1 ORDER BY announcement_id DESC');
    foreach($list as $a) echo '<article class="notice"><span class="kicker">'.h(label($a['announcement_type'])).'</span><h3>'.h($a['title']).'</h3>'.nl2br(h($a['content'])).'</article>';
}
function authPage(){
    global $page;
    requireRole('guest');
    $new=$page==='register';
    $next=getval('next');
    ?>
    <div class="auth">
        <div class="authArt">
            <h2><?=$new?'Start your<br><em>own shelf.</em>':'Pick up where<br><em>you left off.</em>'?></h2>
            <div class="authBooks" aria-hidden="true"><?php foreach(bannerBooks() as $b) echo '<div>'.cover($b).'</div>' ?></div>
        </div>
        <section class="authForm">
            <h1><?=$new?'Create an account':'Welcome back'?></h1>
            <p><?=$new?'Already a member?':'New to Maruf?'?> <a href="?p=<?=$new?'login':'register'?>&next=<?=rawurlencode($next)?>"><?=$new?'Sign in':'Create an account'?></a></p>
            <?php googleButton($next) ?>
            <div class="divider">or</div>
            <?php form($page,null,'stack') ?>
            <input type="hidden" name="next" value="<?=h($next)?>">
            <?php
            if($new){
                field('full_name','Full name');
                field('phone','Phone (optional)','tel','',false);
            }
            field('email','Email','email',input($_POST,'email',150),true,'autocomplete="email" placeholder="you@example.com"');
            echo '<div class="passwordField">';
            field('password',$new?'Password (8+ characters)':'Password','password','',true,$new?'minlength="8" autocomplete="new-password"':'autocomplete="current-password"');
            echo '<button type="button" class="plain" id="peek" aria-label="Show password" aria-pressed="false" hidden>'.icon('eye').'</button></div>';
            ?>
            <button><?=$new?'Create account':'Sign in'?></button>
            </form>
        </section>
    </div>
    <?php
}
function requestBook(){
    global $role,$user;
    echo '<section class="panel narrow"><h1>Request a book</h1><p>Can’t find a title in our catalogue? Tell us about it and our team will check availability.</p>';
    if($role==='guest') echo '<a class="btn" href="?p=login&next=request">Sign in to request a book</a>';
    elseif($role==='customer'){
        echo '<p>We’ll follow up at '.h($user['email']).'.</p>';
        form('request',null,'stack');
        field('requested_title','Book title');
        field('requested_author','Author (optional)','text','',false);
        field('additional_details','Additional details (optional)','textarea','',false);
        echo '<button>Send request</button></form>';
    }else echo '<a href="?p=dashboard&tab=requests">Manage requests →</a>';
    echo '</section>';
}
function bagPage(){
    global $role;
    requireRole('guest','customer');
    $books=basket();
    echo '<h1>Your book bag</h1>';
    if(!$books){
        unset($_SESSION['cart']);
        echo '<p>Your bag is empty.</p><a href="?p=catalogue">Browse catalogue →</a>';
        return;
    }
    $total=0;
    $ok=count($books)===count($_SESSION['cart']);
    echo '<div class="bagLayout">';
    form('update_bag',null,'bagform');
    foreach($books as $b){
        $id=$b['book_id'];
        $quantity=$b['qty'];
        $total+=$quantity*$b['price'];
        echo '<div class="bagline">'.cover($b).'<div><a href="?p=book&id='.$id.'">'.h($b['title']).'</a><p>'.money($b['price']).' each</p>';
        if(isDemoPdf($id)) echo '<small>Demo download · The Night Shelf only</small>';
        else echo '<small>'.(is_file(bookFile($id))?'Includes PDF after approval':'Print edition · Collection only').'</small>';
        if($quantity>$b['quantity_in_stock']){
            $ok=false;
            echo '<strong class="danger">Only '.$b['quantity_in_stock'].' in stock</strong>';
        }
        echo '</div>';
        field("quantity[$id]",'Copies','number',$quantity,true,'min=0');
        echo '<strong>'.money($quantity*$b['price']).'</strong><button class="link danger" name="remove" value="'.$id.'" formnovalidate>Remove</button></div>';
    }
    echo '<div class="sectionHead"><a href="?p=catalogue">← Keep browsing</a><button class="outline">Update bag</button></div></form><div class="panel summary"><h2>Total · '.money($total).'</h2><p>Arrange payment directly with Maruf. Upload your receipt below for staff approval before collection.</p>';
    if(!$ok) echo '<p class="danger">Update your bag to resolve unavailable items.</p>';
    elseif($role==='guest') echo '<a class="btn" href="?p=login&next=bag">Sign in to order</a>';
    else{
        $info=require __DIR__.'/store.php';
        if($info['Payment instructions']) echo '<p>'.nl2br(h($info['Payment instructions'])).'</p>';
        form('checkout',null,'stack');
        foreach($books as $b) echo '<input type="hidden" name="quoted['.$b['book_id'].']" value="'.$b['price'].'">';
        echo '<input type="hidden" name="revision" value="'.hash('sha256',serialize($_SESSION['cart'])).'">';
        field('customer_note','Note to bookstore (optional)','textarea','',false);
        paymentInput();
        echo '<button>Submit order and receipt</button></form>';
    }
    echo '</div></div>';
}
function contact(){
    $info=require __DIR__.'/store.php';
    echo '<section class="panel narrow"><h1>Visit & contact</h1>';
    foreach($info as $key=>$value){
        echo '<p><strong>'.h($key).'</strong><br>';
        if(!$value) echo 'To be confirmed';
        elseif(in_array($key,['Telegram','WhatsApp','Social media'])&&str_starts_with($value,'https://')) echo '<a href="'.h($value).'">'.h($value).'</a>';
        elseif($key==='Email'||$key==='Phone') echo '<a href="'.($key==='Email'?'mailto:':'tel:').h($value).'">'.h($value).'</a>';
        else echo nl2br(h($value));
        echo '</p>';
    }
    echo '<a href="?p=request">Request a book →</a></section>';
}
