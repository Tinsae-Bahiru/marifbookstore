<?php
function emptyPage($icon,$title,$message,$target='',$label=''){
    ?>
    <section class="panel empty">
        <h3><?=h($title)?></h3><p><?=h($message)?></p>
        <?php if($target): ?><a class="btn compact" href="?p=<?=h($target)?>"><?=h($label)?></a><?php endif ?>
    </section>
    <?php
}

function dashboardNav(){
    global $page,$user,$role;
    if($page==='manage') return;
    $tab=getval('tab')?:'overview';
    if($role==='customer'){
        ?>
        <div class="readerHead">
            <?=avatar($user)?>
            <div><small>Customer dashboard</small><h1><?=h($user['full_name'])?></h1></div>
        </div>
        <nav class="tabs readerNav" aria-label="Your account">
        <?php foreach(customerTabs() as $key=>[$label,$icon]): ?>
            <a href="?p=dashboard&tab=<?=$key?>" class="<?=$key===$tab?'active':''?>"><?=icon($icon).$label?></a>
        <?php endforeach ?>
        </nav>
        <?php
    }else{
        $headings=['overview'=>'Overview','profile'=>'My profile','orders'=>'Orders','requests'=>'Book requests','reports'=>'Reports','reviews'=>'Reviews'];
        echo '<div class="workspaceHead"><h1>'.h($headings[$tab]??'Dashboard').'</h1>';
        if($role==='admin' && $tab==='overview') echo '<a class="btn compact" href="?p=manage&t=books&edit=0">+ Add book</a>';
        echo '</div>';
    }
}

function readerOverview(){
    global $uid;
    $library=purchasedBooks($uid);
    $orders=one('SELECT COUNT(*) n FROM orders WHERE customer_id=?',[$uid]);
    $requests=one('SELECT COUNT(*) n FROM book_requests WHERE customer_id=?',[$uid]);
    echo '<div class="metrics">';
    metric('dashboard&tab=library','books','Purchased books',count($library));
    metric('dashboard&tab=orders','bag','My orders',$orders['n']);
    metric('wishlist','heart','Wishlist',count(wishlist()));
    metric('dashboard&tab=requests','reviews','Book requests',$requests['n']);
    echo '</div><div class="sectionHead"><h2>My library</h2><a href="?p=dashboard&tab=library">Open library →</a></div>';
    libraryBooks(array_slice($library,0,2));
    $saved=wishlist();
    if($saved){
        $picks=array_filter(books(),fn($book)=>in_array($book['book_id'],$saved,true));
    }else{
        $picks=books('staff_pick',false,5);
    }
    if($picks){
        $label=$saved?'From your wishlist':'Staff picks';
        $target=$saved?'dashboard&tab=wishlist':'catalogue&shelf=staff_pick';
        echo '<div class="sectionHead"><h2>'.$label.'</h2><a href="?p='.$target.'">View all →</a></div>';
        cards(array_slice($picks,0,5));
    }
}

function orderCard($o,$customer){
    global $role;
    $id=$o['order_id'];
    $status=$o['order_status'];
    $items=rows('SELECT i.*,b.title,b.author,b.cover_image FROM order_items i JOIN books b USING(book_id) WHERE order_id=?',[$id]);
    ?>
    <article class="panel order">
        <header><strong>Order #<?=$id?></strong>
            <small><?=date('M j, Y',strtotime($o['order_date']))?></small>
            <span class="tag <?=$status?>"><?=label($status)?></span>
        </header>
        <?php if(!$customer): ?>
            <p><?=h(implode(' · ',array_filter([$o['full_name'],$o['email'],$o['phone']])))?></p>
        <?php endif ?>
        <?php foreach($items as $item): ?>
            <div class="bookLine">
                <?=cover($item)?>
                <div><strong><?=h($item['title'])?></strong><small><?=h($item['author'])?> · Qty <?=$item['quantity']?></small></div>
                <?php if($customer && in_array($status,['confirmed','completed'])) downloadLink($item['book_id']); ?>
                <?php if($role==='admin' && !is_file(bookFile($item['book_id']))): ?>
                    <a class="pdfLink" href="?p=pdf&id=<?=$item['book_id']?>">Upload PDF</a>
                <?php endif ?>
                <b><?=money($item['line_total'])?></b>
            </div>
        <?php endforeach ?>
        <?php if($o['customer_note']): ?><p><?=h($o['customer_note'])?></p><?php endif ?>
        <div class="orderTotal"><strong>Total · <?=money($o['total_amount'])?></strong>
        <?php paymentPanel($o,$customer) ?>
        </div>
    </article>
    <?php
}

function dashboard(){
    global $role,$uid,$user;
    requireRole('customer','staff','admin');
    $customer=$role==='customer';
    $tab=getval('tab')?:'overview';
    dashboardNav();
    if($tab==='library'){libraryPage();return;}
    if($tab==='wishlist'){wishlistPage();return;}
    if($tab==='profile'){profilePage($user);return;}
    if($tab==='my_reviews'){
        requireRole('customer');
        $reviews=rows('SELECT title,rating,review_text,review_status FROM reviews JOIN books USING(book_id) WHERE customer_id=? ORDER BY review_id DESC',[$uid]);
        echo '<h2>My reviews</h2>';
        if(!$reviews) emptyPage('reviews','No reviews yet','Open a book in the store to write one.','catalogue','Browse books');
        foreach($reviews as $r){
            echo '<article class="myReview"><h3>'.h($r['title']).'</h3><span class="tag '.($r['review_status']==='pending'?'waiting':'').'">'.label($r['review_status']).'</span>
                <p>'.str_repeat('★',$r['rating']).'<br>'.nl2br(h($r['review_text'])).'</p></article>';
        }
        return;
    }
    if(in_array($tab,['reports','reviews'],true)) requireRole('admin');
    if($tab==='reports'){
        echo '<h2>Orders by status</h2><p>Amounts in ETB reflect submitted orders. Cancelled orders are shown separately.</p>';
        dataTable(rows('SELECT order_status,COUNT(*) AS orders,SUM(total_amount) AS amount_etb FROM orders GROUP BY order_status'));
        echo '<h2>Inventory by category</h2>';
        dataTable(rows('SELECT category_name,COUNT(book_id) AS titles,COALESCE(SUM(quantity_in_stock),0) AS copies,COALESCE(SUM(quantity_in_stock*price),0) AS value_etb FROM categories LEFT JOIN books USING(category_id) GROUP BY category_id,category_name ORDER BY category_name'));
        echo '<h2>Approved ratings</h2>';
        dataTable(rows("SELECT title,COUNT(*) AS reviews,ROUND(AVG(rating),1) AS average_rating FROM reviews JOIN books USING(book_id) WHERE review_status='approved' GROUP BY books.book_id,title ORDER BY average_rating DESC"));
        return;
    }
    if($tab==='reviews'){

        $reviews=rows('SELECT r.*,title,full_name FROM reviews r JOIN users ON user_id=customer_id JOIN books USING(book_id) ORDER BY review_status,review_id DESC');
        if(!$reviews) echo '<p>No reviews yet.</p>';
        foreach($reviews as $r){
            echo '<article class="panel"><span class="tag">'.label($r['review_status']).'</span><h3>'.h($r['title']).' · '.$r['rating'].'/5</h3><small>'.h($r['full_name']).' · '.$r['created_at'].'</small><p>'.h($r['review_text']).'</p>';
            form('moderate',$r['review_id'],'row');
            echo '<button name="status" value="approved">Approve</button><button class="outline" name="status" value="rejected">Reject</button><button class="link danger" name="status" value="delete">Delete</button></form></article>';
        }
        return;
    }
    $scope=$customer?' WHERE customer_id=?':'';
    $args=$customer?[$uid]:[];
    if($tab==='overview'){
        if($customer) readerOverview();
        else storeOverview();
    }
    if(in_array($tab,['overview','orders'])){
        if($tab==='overview' && $customer && !one('SELECT order_id FROM orders WHERE customer_id=? LIMIT 1',[$uid])) return;
        if($tab==='overview') echo '<div class="sectionHead"><h2>Recent orders</h2><a href="?p=dashboard&tab=orders">View all →</a></div>';
        elseif($customer) echo '<h2>My orders</h2>';
        $orders=rows("SELECT o.*,u.full_name,u.email,u.phone,s.full_name AS processor FROM orders o JOIN users u ON u.user_id=o.customer_id LEFT JOIN users s ON s.user_id=o.processed_by$scope ORDER BY order_id DESC".($tab==='overview'?' LIMIT 3':''),$args);
        if(!$orders) emptyPage('bag','No orders yet',$customer?'Your orders will appear here after checkout.':'New orders will appear here.');
        foreach($orders as $o) orderCard($o,$customer);
    }
    if($tab==='requests' || (!$customer && $tab==='overview')){
        if($customer) echo '<div class="sectionHead"><h2>Book requests</h2><a href="?p=request">+ New request</a></div>';
        elseif($tab==='overview') echo '<h2>Book requests</h2>';
        $requests=rows("SELECT r.*,full_name,email,phone FROM book_requests r JOIN users ON user_id=customer_id$scope ORDER BY request_id DESC".($tab==='overview'?' LIMIT 3':''),$args);
        if(!$requests && $tab==='requests') emptyPage('reviews','No requests yet',$customer?'Looking for a title we don’t have? Send us a request.':'New requests will appear here.');
        elseif(!$requests) echo '<p>No requests yet.</p>';
        foreach($requests as $r){
            echo '<article class="panel"><div class="row"><strong>'.h($r['requested_title']).'</strong>'.h($r['requested_author']).'<span class="tag">'.label($r['request_status']).'</span></div><p>'.h($r['additional_details']).'</p><small>'.$r['submitted_at'].'</small>';
            if(!$customer){
                echo '<p>'.h(implode(' · ',array_filter([$r['full_name'],$r['email'],$r['phone']]))).'</p>';
                form('request_status',$r['request_id'],'row');
                field('status','Request status',options(['new','in_progress','fulfilled','closed']),$r['request_status']);
                echo '<button>Update request</button></form>';
            }
            echo '</article>';
        }
    }
}
