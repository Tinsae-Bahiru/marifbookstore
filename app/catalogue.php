<?php
const SHELVES=['featured'=>'Featured books','new'=>'New arrivals','bestseller'=>'Bestsellers','staff_pick'=>'Staff picks'];
function books($shelf='',$filter=false,$limit=0){
    $sql="SELECT b.*,c.category_name,r.average_rating,r.review_count,s.display_order FROM books b
        JOIN categories c USING(category_id)
        LEFT JOIN (SELECT book_id,ROUND(AVG(rating),1) average_rating,COUNT(*) review_count FROM reviews WHERE review_status='approved' GROUP BY book_id) r USING(book_id)
        LEFT JOIN book_recommendations s ON b.book_id=s.book_id AND s.recommendation_type=? WHERE 1=1";
    $args=[$shelf];
    $sql.=match($shelf){
        'new'=>' AND b.is_new_arrival=1',
        'bestseller'=>' AND COALESCE(s.is_active,b.is_bestseller)=1',
        'featured','staff_pick'=>' AND s.is_active=1',
        default=>''
    };
    $sort='default';
    if($filter){
        if(($q=getval('q'))!==''){
            $sql.=' AND (b.title LIKE ? OR b.author LIKE ? OR c.category_name LIKE ?)';
            $term='%'.strtr($q,['%'=>'\\%','_'=>'\\_']).'%';
            array_push($args,$term,$term,$term);
        }
        foreach(['category'=>'b.category_id =','language'=>'b.language =','min'=>'b.price >=','max'=>'b.price <='] as $key=>$expr){
            if(($val=getval($key))==='') continue;
            $sql.=" AND $expr ?";
            $args[]=match($key){'category'=>integer($val),'language'=>$val,default=>decimal($val)};
        }
        if(getval('min')!==''&&getval('max')!==''&&getval('min')>getval('max')) fail('Minimum price exceeds maximum price.');
        if(getval('stock')) $sql.=' AND b.quantity_in_stock>0';
        $sort=getval('sort');
    }
    $sql.=' ORDER BY '.match($sort){
        'low'=>'b.price','high'=>'b.price DESC','title'=>'b.title','rating'=>'r.average_rating DESC','latest'=>'b.book_id DESC',
        default=>'s.display_order IS NULL,s.display_order,'.($shelf==='new'?'b.book_id DESC':'b.book_id')
    }.',b.book_id';
    if($limit) $sql.=' LIMIT '.(int)$limit;
    return rows($sql,$args);
}
function cover($b){
    $image=$b['cover_image']?:'assets/blank.svg';
    if(preg_match('~^covers/[0-9]+\.svg$~',$image)){
        $jpg=str_replace('.svg','.jpg',$image);
        if(is_file(__DIR__.'/../public/'.$jpg)) $image=$jpg;
    }
    return '<img class="cover" src="'.h($image).'" alt="'.h($b['title']).'">';
}
function cards($list){
    if(!$list){echo '<div class="panel"><h3>No matching books</h3><p>Try a different search or tell us which book you’re looking for.</p><a href="?p=request">Request a book →</a></div>';return;}
    echo '<div class="cards">';
    $saved=wishlist();
    foreach($list as $b){
        echo '<div class="product">';
        wishButton($b['book_id'],$saved);
        echo '<a class="card" href="?p=book&id='.$b['book_id'].'"><div class="jacket">'.cover($b).'</div><h3>'.h($b['title']).'</h3><div class="muted">'.h($b['author']).'</div><div class="price">'.money($b['price']);
        if(!$b['quantity_in_stock']) echo '<small>Sold out</small>';
        elseif($b['review_count']) echo '<small><b>★</b> '.$b['average_rating'].'</small>';
        echo '</div></a></div>';
    }
    echo '</div>';
}
function catalogue(){
    $shelf=choice(getval('shelf'),['',...array_keys(SHELVES)]);
    echo '<h1>'.(SHELVES[$shelf]??'Store').'</h1><button type="button" class="outline filterToggle" aria-expanded="false" aria-controls="filters">Search and filters</button><form class="filters" id="filters"><input type="hidden" name="p" value="catalogue">';
    field('q','Search','search',getval('q'),false,'placeholder="Title or author"');
    field('shelf','Collection',[''=>'All books']+SHELVES,$shelf,false);
    field('category','Category',[''=>'All categories']+array_column(rows('SELECT * FROM categories ORDER BY category_name'),'category_name','category_id'),getval('category'),false);
    field('language','Language',[''=>'All languages']+array_column(rows('SELECT DISTINCT language FROM books ORDER BY language'),'language','language'),getval('language'),false);
    foreach(['min','max'] as $k) field($k,ucfirst($k).' ETB','number',getval($k),false,'min=0 step=0.01');
    field('sort','Sort by',[''=>'Default','low'=>'Price ↑','high'=>'Price ↓','title'=>'Title A–Z','rating'=>'Top rated','latest'=>'Newest'],getval('sort'),false);
    echo '<label class="check"><input type="checkbox" name="stock" value="1" '.(getval('stock')?'checked':'').'> In stock</label><div class="filterActions"><button>Apply filters</button><a href="?p=catalogue">Reset</a></div></form>';
    $list=books($shelf,true);
    echo '<p class="count">'.count($list).(count($list)===1?' book':' books').'</p>';
    cards($list);
}
function detail(){
    global $role;
    $id=integer(getval('id'));
    $b=one('SELECT * FROM books JOIN categories USING(category_id) WHERE book_id=?',[$id]);
    if(!$b){http_response_code(404);fail('Book not found.');}
    $reviews=rows("SELECT rating,review_text,r.created_at AS posted,full_name FROM reviews r JOIN users u ON r.customer_id=u.user_id WHERE book_id=? AND review_status='approved' ORDER BY posted DESC",[$id]);
    echo '<a href="?p=catalogue">← All books</a><div class="detail"><div class="jacket">'.cover($b).'</div><div><a class="kicker" href="?p=catalogue&category='.$b['category_id'].'">'.h($b['category_name']).'</a><h1>'.h($b['title']).'</h1><h3>by '.h($b['author']).'</h3>';
    if($reviews) echo '<a href="#reviews">★ '.round(array_sum(array_column($reviews,'rating'))/count($reviews),1).' · '.count($reviews).' reviews</a>';
    echo '<p>'.nl2br(h($b['description'])).'</p><p>Language · '.h($b['language']).'<br>Publisher · '.h($b['publisher']?:'Unlisted').'</p><h2>'.money($b['price']).'</h2>';
    if(isDemoPdf($id)) echo '<p class="format">'.icon('download').' Demo PDF only · The Night Shelf</p>';
    elseif(is_file(bookFile($id))) echo '<p class="format">'.icon('download').' PDF included after payment approval</p>';
    else echo '<p>Print edition · No PDF currently available</p>';
    echo '<div class="saveDetail">';
    wishButton($id,wishlist());
    echo ' Wishlist</div>';
    if($b['quantity_in_stock']){
        echo '<p>'.$b['quantity_in_stock'].' copies in stock</p>';
        if(in_array($role,['guest','customer'])){
            form('add',$id,'row');
            field('quantity','Quantity','number',1,true,'min="1" max="'.$b['quantity_in_stock'].'"');
            echo '<button>'.icon('bag').($role==='guest'?' Sign in to add to bag':' Add to bag').'</button></form>';
        }
    }else echo '<strong>Out of stock</strong> · <a href="?p=contact">Ask about restocking</a>';
    echo '</div></div><h2 id="reviews">Reader reviews</h2>';
    if(!$reviews) echo '<p>No approved reviews yet.</p>';
    foreach($reviews as $r) echo '<article class="review"><strong>'.h($r['full_name']).'</strong> · '.str_repeat('★',$r['rating']).'<p>'.nl2br(h($r['review_text'])).'</p></article>';
    if($role==='guest') echo '<a href="?p=login&next=book%26id%3D'.$id.'">Sign in to write a review →</a>';
    if($role==='customer'){
        form('review',$id,'panel stack');
        field('rating','Your rating',[5=>'★★★★★',4=>'★★★★',3=>'★★★',2=>'★★',1=>'★']);
        field('review_text','Your review','textarea');
        echo '<button>Submit for approval</button></form>';
    }
}
