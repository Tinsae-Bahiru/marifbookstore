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
    $shelved=[];
    foreach(books() as $b) $shelved[$b['category_id']][]=$b;
    echo '<h1>Categories</h1><div class="categoryList bookcase">';
    foreach(rows('SELECT * FROM categories ORDER BY category_name') as $c){
        $list=$shelved[$c['category_id']]??[];
        $total=count($list);
        // Show up to five covers. The fuller the category, the wider its part of the shelf.
        $shown=array_slice($list,0,5);
        ?>
        <a class="hold<?=count($shown)?>" href="?p=catalogue&category=<?=$c['category_id']?>">
            <span class="shelfRow" aria-hidden="true"><?php foreach($shown as $b) echo cover($b) ?></span>
            <span class="shelfName"><?=h($c['category_name'])?></span>
            <small><?=$total===0?'No books yet':$total.($total===1?' book':' books')?></small>
        </a>
        <?php
    }
    echo '</div>';
}
function aboutPage(){
    ?>
    <section class="about">
        <img src="assets/shelves.jpg" alt="Shelves filled with books">
        <h1>Maruf Bookstore</h1>
        <div class="aboutText">
            <p>Our shelves bring together Ethiopian literature, international fiction, memoir and more.</p>
            <ul>
                <li><a href="?p=catalogue"><?=icon('books')?> Browse the store</a></li>
                <li><a href="?p=request"><?=icon('search')?> Ask us to find a book</a></li>
                <li><a href="?p=contact"><?=icon('reviews')?> Get in touch</a></li>
            </ul>
        </div>
    </section>
    <?php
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
    global $role,$user,$uid;
    $books=bannerBooks();
    ?>
    <div class="request">
        <section class="requestArt">
            <h1>Can’t find<br><em>your book?</em></h1>
            <div class="gapShelf" aria-hidden="true">
                <?php if($books) echo cover($books[0]) ?>
                <div class="missingBook"><strong id="wantedTitle">Your book</strong><span id="wantedAuthor"></span></div>
                <?php foreach(array_slice($books,1,2) as $b) echo cover($b) ?>
            </div>
        </section>
        <section class="requestForm">
        <?php if($role==='customer'): ?>
            <h2>Request a book</h2>
            <p>Our team will check availability and follow up at <?=h($user['email'])?>.</p>
            <?php
            form('request',null,'stack');
            field('requested_title','Book title','text','',true,'maxlength="255"');
            field('requested_author','Author (optional)','text','',false,'maxlength="150"');
            field('additional_details','Edition, language or anything else (optional)','textarea','',false);
            echo '<button>Send request</button></form>';
            $sent=rows('SELECT requested_title,request_status FROM book_requests WHERE customer_id=? ORDER BY request_id DESC LIMIT 3',[$uid]);
            if($sent){
                echo '<div class="sentRequests"><h3>Your requests</h3>';
                foreach($sent as $r) echo '<p>'.h($r['requested_title']).'<span class="tag">'.label($r['request_status']).'</span></p>';
                echo '<a href="?p=dashboard&tab=requests">See all requests</a></div>';
            }
            ?>
        <?php elseif($role==='guest'): ?>
            <h2>Request a book</h2>
            <p>Tell us the title and our team will check availability. Sign in first so we know who to reply to.</p>
            <div class="actions">
                <a class="btn" href="?p=login&next=request">Sign in</a>
                <a class="btn outline" href="?p=register&next=request">Create an account</a>
            </div>
        <?php else: ?>
            <h2>Customer requests</h2>
            <p>Customers send requests from this page. Their requests are in your dashboard.</p>
            <a class="btn" href="?p=dashboard&tab=requests">Manage requests</a>
        <?php endif ?>
        </section>
    </div>
    <?php
}
function emptyBag(){
    ?>
    <section class="emptyBag">
        <h1>Your bag is <em>empty.</em></h1>
        <a class="btn" href="?p=catalogue">Browse the store <?=icon('right')?></a>
    </section>
    <?php
    $picks=books('staff_pick',false,6);
    if(!$picks) return;
    echo '<div class="sectionHead"><h2>Staff picks</h2><a href="?p=catalogue&shelf=staff_pick">View all '.icon('right').'</a></div>';
    cards($picks);
}
function bagPage(){
    global $role;
    requireRole('guest','customer');
    $books=basket();
    if(!$books){
        unset($_SESSION['cart']);
        emptyBag();
        return;
    }
    $total=0;
    $copies=array_sum($_SESSION['cart']);
    $ok=count($books)===count($_SESSION['cart']);
    echo '<h1>Your bag</h1><div class="bagLayout">';
    form('update_bag',null,'bagform');
    foreach($books as $b){
        $id=$b['book_id'];
        $quantity=$b['qty'];
        $total+=$quantity*$b['price'];
        echo '<div class="bagline"><a href="?p=book&id='.$id.'" tabindex="-1" aria-hidden="true">'.cover($b).'</a>
            <div class="bagBook"><a href="?p=book&id='.$id.'">'.h($b['title']).'</a><p>'.h($b['author']).'</p>';
        if(isDemoPdf($id)) echo '<small>Demo download · The Night Shelf only</small>';
        else echo '<small>'.(is_file(bookFile($id))?'Includes PDF after approval':'Print edition · Collection only').'</small>';
        if($quantity>$b['quantity_in_stock']){
            $ok=false;
            echo '<strong class="danger">Only '.$b['quantity_in_stock'].' in stock</strong>';
        }
        echo '</div>';
        field("quantity[$id]",'Copies','number',$quantity,true,'min=0');
        echo '<div class="linePrice"><strong>'.money($quantity*$b['price']).'</strong>';
        if($quantity>1) echo '<small>'.money($b['price']).' each</small>';
        echo '<button class="link danger" name="remove" value="'.$id.'" aria-label="Remove '.h($b['title']).'" formnovalidate>Remove</button></div></div>';
    }
    echo '<div class="bagActions"><a href="?p=catalogue">Keep browsing</a><button class="outline">Update bag</button></div></form>
        <section class="summary"><h2>Order total</h2><div class="sum"><span>'.$copies.($copies===1?' copy':' copies').'</span><strong>'.money($total).'</strong></div>
        <p>Arrange payment directly with Maruf, then upload your receipt. Staff approve it before collection.</p>';
    if(!$ok) echo '<p class="danger">Update your bag to resolve unavailable items.</p>';
    elseif($role==='guest') echo '<a class="btn" href="?p=login&next=bag">Sign in to order</a>';
    else{
        $payment=storeInfo()['Payment instructions']??'';
        if($payment) echo '<p>'.nl2br(h($payment)).'</p>';
        form('checkout',null,'stack');
        foreach($books as $b) echo '<input type="hidden" name="quoted['.$b['book_id'].']" value="'.$b['price'].'">';
        echo '<input type="hidden" name="revision" value="'.hash('sha256',serialize($_SESSION['cart'])).'">';
        field('customer_note','Note to bookstore (optional)','textarea','',false);
        paymentInput();
        echo '<button>Submit order and receipt</button></form>';
    }
    echo '</section></div>';
}
// Only the details the bookstore has confirmed in store.php.
function storeInfo(){
    return array_filter(require __DIR__.'/store.php',fn($value)=>$value!=='' && !str_contains($value,'to be confirmed'));
}
function storeDetail($name,$value){
    $link=match(true){
        $name==='Email'=>'mailto:'.$value,
        $name==='Phone'=>'tel:'.$value,
        in_array($name,['Telegram','WhatsApp','Social media'],true) && str_starts_with($value,'https://')=>$value,
        default=>''
    };
    return $link?'<a href="'.h($link).'">'.h($value).'</a>':nl2br(h($value));
}
function contact(){
    $info=storeInfo();
    ?>
    <section class="contact">
        <div class="contactText">
            <h1>Visit & contact</h1>
            <p>Maruf is a bookstore in Ethiopia.</p>
            <?php if($info): ?>
                <dl><?php foreach($info as $name=>$value) echo '<div><dt>'.h($name).'</dt><dd>'.storeDetail($name,$value).'</dd></div>' ?></dl>
            <?php else: ?>
                <p>Our address, phone number and opening hours will be listed here once they are confirmed.</p>
            <?php endif ?>
            <h2>Looking for a book?</h2>
            <p>Send us the title and our team will check availability.</p>
            <a class="btn" href="?p=request">Request a book <?=icon('right')?></a>
        </div>
        <img src="assets/hero.jpg" alt="Two old books lying open on a table">
    </section>
    <?php
}
