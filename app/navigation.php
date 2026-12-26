<?php
function icon($key){
    $path=match($key){
        'lock'=>'M6 10h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2Zm1 0V7a5 5 0 0 1 10 0v3m-5 5v2',
        'eye'=>'M2 12q10-16 20 0-10 16-20 0ZM15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
        'camera'=>'M3 7h4l2-3h6l2 3h4a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V8a1 1 0 0 1 1-1ZM16 13a4 4 0 1 1-8 0 4 4 0 1 1 8 0Z',
        'upload'=>'M12 16V3m-5 5 5-5 5 5M4 14v6h16v-6',
        'download'=>'M12 3v13m-5-5 5 5 5-5M4 16v5h16v-5',
        'down'=>'M6 9l6 6 6-6',
        'clock'=>'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM12 7v5l4 2',
        'requests'=>'M4 4h16v16H4zM8 9h8m-8 5h5',
        'bag'=>'M4 7h16l1 14H3L4 7ZM8 9V6a4 4 0 0 1 8 0v3',
        'search'=>'M18 10.5a7.5 7.5 0 1 1-15 0 7.5 7.5 0 1 1 15 0ZM16 16l5 5',
        'person'=>'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM4 21v-2a8 6 0 0 1 16 0v2',
        'right'=>'M4 12h16m-6-6 6 6-6 6',
        'left'=>'M20 12H4m6-6-6 6 6 6',
        'heart'=>'M12 21 3.6 12.8A5.75 5.75 0 0 1 12 5a5.75 5.75 0 0 1 8.4 7.8Z',
        'moon'=>'M20.9 14A9 9 0 0 1 10 3.1 9 9 0 1 0 20.9 14Z',
        'sun'=>'M17 12a5 5 0 1 1-10 0 5 5 0 1 1 10 0ZM12 1v2m0 18v2M1 12h2m18 0h2M4 4l1.5 1.5m13 13L20 20M4 20l1.5-1.5m13-13L20 4',
        'overview'=>'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
        'reviews'=>'M3 4h18v13H8l-5 4zM7 9h10M7 13h6',
        'reports'=>'M3 3v18h18M8 16v-4m5 4V6m5 10V9',
        'categories'=>'M3 7h18M3 12h14M3 17h10',
        'announcements'=>'M3 9h5l12-6v17L8 15H3zM6 15l2 6h4l-2-5',
        'menu'=>'M3 6h18M3 12h18M3 18h18',
        'logout'=>'M9 4H4v16h5m0-8h12m-5-5 5 5-5 5',
        default=>'M12 6Q8 3 2 4v15q6-1 10 2 4-3 10-2V4q-6-1-10 2v15'
    };
    return '<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="'.$path.'"/></svg>';
}
function customerTabs(){
    return [
        'overview'=>['Overview','overview'],
        'library'=>['My library','books'],
        'orders'=>['My orders','bag'],
        'wishlist'=>['Wishlist','heart'],
        'requests'=>['Book requests','requests'],
        'my_reviews'=>['My reviews','reviews'],
        'profile'=>['Profile','person']
    ];
}
function logo(){
    global $internal;
    $destination=$internal?'dashboard':'home';
    ?>
    <a class="logo" href="?p=<?=$destination?>" aria-label="Maruf Bookstore">
        <svg width="43" height="40" viewBox="0 0 52 46" aria-hidden="true">
            <path fill="#d78341" d="M26 1Q38 11 26 20Q14 11 26 1"/>
            <path fill="currentColor" d="M6 8Q23 12 25 26v11Q20 24 6 21ZM46 8Q29 12 27 26v11Q32 24 46 21ZM1 22q19 3 25 21Q17 34 1 34ZM51 22Q32 25 26 43q9-9 25-9Z"/>
        </svg>
        <span>Maruf<small>BOOKSTORE</small></span>
    </a>
    <?php
}

function accountMenu(){
    global $user,$role,$internal;
    if($role==='guest'){
        echo '<a class="btn signin" href="?p=login">Sign in</a>';
        return;
    }
    $items=$internal?['profile'=>['My profile','person']]:customerTabs();
    ?>
    <details class="account">
        <summary aria-label="My account">
            <?=avatar($user)?>
            <span class="accountName"><?=h($user['full_name'])?><small><?=$internal?label($role):'My account'?></small></span>
            <?=icon('down')?>
        </summary>
        <div class="dropdown">
            <div class="identity"><?=avatar($user)?><div><?=h($user['full_name'])?><small><?=h($user['email'])?></small></div></div>
            <?php foreach($items as $tab=>[$name,$symbol]): ?>
                <a href="?p=dashboard&tab=<?=$tab?>"><?=icon($symbol)?><?=$tab==='overview'?'My account':$name?></a>
            <?php endforeach ?>
            <?php form('logout')?><button class="plain"><?=icon('logout')?> Sign out</button></form>
        </div>
    </details>
    <?php
}

function sidebar(){
    global $role,$page;
    $links=['overview'=>['Overview','overview'],'orders'=>['Orders','bag'],'requests'=>['Book requests','requests']];
    if($role==='admin') $links+=['reviews'=>['Reviews','reviews'],'reports'=>['Reports','reports']];
    ?>
    <aside class="side">
        <nav class="mainnav" id="navigation" aria-label="Dashboard">
            <div class="kicker">Workspace</div>
            <?php foreach($links as $key=>[$name,$symbol]):
                $active=$page==='dashboard' && (getval('tab')?:'overview')===$key; ?>
                <a <?=$active?'aria-current="page"':''?> href="?p=dashboard&tab=<?=$key?>"><?=icon($symbol).$name?></a>
            <?php endforeach ?>
            <?php if($role==='admin'): ?>
                <div class="kicker">Manage</div>
                <?php foreach(EDITORS as $key=>$def):
                    $active=($page==='manage' && getval('t')===$key) || ($page==='pdf' && $key==='books');
                    $symbol=['users'=>'person','book_recommendations'=>'heart'][$key]??$key; ?>
                    <a <?=$active?'aria-current="page"':''?> href="?p=manage&t=<?=$key?>"><?=icon($symbol)?><?=$key==='book_recommendations'?'Recommendations':label($key)?></a>
                <?php endforeach ?>
            <?php endif ?>
        </nav>
    </aside>
    <?php
}

function headerView(){
    global $role,$internal;
    $bagCount=array_sum($_SESSION['cart']??[]);
    ?>
    <header class="top"><div class="wrap mast">
        <button class="plain" id="menu" aria-expanded="false" aria-controls="navigation" aria-label="Toggle navigation"><?=icon('menu')?></button>
        <?php logo() ?>
        <?php if($internal): ?>
            <span class="roleLabel"><?=label($role)?> dashboard</span>
        <?php else: ?>
            <form class="search" role="search"><input type="hidden" name="p" value="catalogue">
                <input type="search" name="q" maxlength="255" aria-label="Search books" placeholder="Search by title or author" value="<?=h(is_string($_GET['q']??null)?$_GET['q']:'')?>">
                <button aria-label="Search"><?=icon('search')?></button>
            </form>
        <?php endif ?>
        <div class="tools">
            <button id="theme" class="plain" aria-label="Toggle dark mode"><?=icon('moon').icon('sun')?></button>
            <?php if(!$internal): ?>
                <a class="tool" href="?p=wishlist" aria-label="Wishlist"><?=icon('heart')?><span class="toolName">Wishlist</span></a>
                <a class="tool bag" href="?p=bag" aria-label="Bag, <?=$bagCount?> <?=$bagCount===1?'copy':'copies'?>"><?=icon('bag')?><span class="toolName">Bag</span><?php if($bagCount): ?><b><?=$bagCount?></b><?php endif ?></a>
            <?php endif ?>
            <?php accountMenu() ?>
        </div>
    </div></header>
    <?php
    if($internal) sidebar();
    else storeNav();
}

function storeNav(){
    global $page;
    $shelf=$page==='catalogue'?($_GET['shelf']??''):'';
    // A book belongs to the store, so its page keeps "Store" marked.
    $current=($page==='book' || ($page==='catalogue' && $shelf===''))?'catalogue':$page;
    ?>
    <nav class="mainnav storeNav" id="navigation" aria-label="Store"><div class="wrap">
        <div class="navMain">
        <?php foreach(['home'=>'Home','catalogue'=>'Store','categories'=>'Categories','request'=>'Request a book'] as $key=>$text): ?>
            <a href="?p=<?=$key?>" <?=$current===$key && $shelf===''?'aria-current="page"':''?>><?=$text?></a>
        <?php endforeach ?>
        </div>
        <div class="navShelves">
        <?php foreach(['new','bestseller','staff_pick'] as $key): ?>
            <a href="?p=catalogue&shelf=<?=$key?>" <?=$shelf===$key?'aria-current="page"':''?>><?=SHELVES[$key]?></a>
        <?php endforeach ?>
        </div>
        <div class="navInfo">
            <a class="mobileWish" href="?p=wishlist">Wishlist</a>
            <a href="?p=about" <?=$page==='about'?'aria-current="page"':''?>>About</a>
            <a href="?p=contact" <?=$page==='contact'?'aria-current="page"':''?>>Contact</a>
        </div>
    </div></nav>
    <?php
}

function footerLinks($title,$links){
    echo '<nav class="footer'.h($title).'" aria-label="'.h($title).'"><h2>'.h($title).'</h2>';
    foreach($links as $target=>$text) echo '<a href="?p='.h($target).'">'.h($text).'</a>';
    echo '</nav>';
}

function footerView(){
    global $role;
    $shop=['catalogue'=>'All books','categories'=>'All categories'];
    foreach(SHELVES as $key=>$name) $shop["catalogue&shelf=$key"]=$name;

    // The footer is also shown on the error page, when the database may be down.
    $categories=[];
    try{
        foreach(rows('SELECT DISTINCT category_id,category_name FROM categories JOIN books USING(category_id) ORDER BY category_name LIMIT 8') as $c){
            $categories['catalogue&category='.$c['category_id']]=$c['category_name'];
        }
    }catch(PDOException){}

    $account=$role==='customer'
        ?['dashboard'=>'My account','dashboard&tab=library'=>'My library','dashboard&tab=orders'=>'My orders','wishlist'=>'Wishlist','bag'=>'Bag']
        :['login'=>'Sign in','register'=>'Create an account','bag'=>'Bag'];
    $details=array_intersect_key(storeInfo(),array_flip(['Location','Opening hours','Phone','Email']));
    ?>
    <footer class="siteFooter">
        <div class="ridge" aria-hidden="true"></div>
        <div class="ground"><div class="wrap">
            <div class="footerGrid">
                <div class="footerBrand"><?php logo() ?>
                    <?php foreach($details as $name=>$value) echo '<p>'.storeDetail($name,$value).'</p>' ?>
                </div>
                <?php
                footerLinks('Shop',$shop);
                if($categories) footerLinks('Categories',$categories);
                footerLinks('Bookstore',['request'=>'Request a book','about'=>'About us','contact'=>'Contact']);
                footerLinks('Account',$account);
                ?>
            </div>
            <small class="copyright">© <?=date('Y')?> Maruf Bookstore</small>
        </div></div>
    </footer>
    <?php
}
