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
    if(!$list){
        ?>
        <div class="noBooks">
            <h2>No matching books</h2>
            <p>Try fewer filters, or ask us to find the book for you.</p>
            <a class="btn" href="?p=request">Request a book</a>
        </div>
        <?php
        return;
    }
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

/* Store page */
const SORTS=[''=>'Default','low'=>'Price, low to high','high'=>'Price, high to low','title'=>'Title A–Z','rating'=>'Top rated','latest'=>'Newest'];

// A link to the store that keeps the chosen filters, apart from the given changes.
function storeLink($changes=[]){
    $filters=[];
    foreach(['shelf','q','category','language','min','max','stock','sort'] as $key) $filters[$key]=getval($key);
    $filters=array_filter(array_merge($filters,$changes),fn($value)=>$value!=='');
    return '?'.http_build_query(['p'=>'catalogue']+$filters);
}

// The filters in use, as text the customer can click to remove.
function activeFilters($categories){
    $active=[];
    if(getval('q')!=='') $active['q']='“'.getval('q').'”';
    if(isset($categories[getval('category')])) $active['category']=$categories[getval('category')];
    if(getval('language')!=='') $active['language']=getval('language');
    if(getval('min')!=='') $active['min']='From '.getval('min').' ETB';
    if(getval('max')!=='') $active['max']='Up to '.getval('max').' ETB';
    if(getval('stock')) $active['stock']='In stock';
    return $active;
}

function catalogue(){
    $shelf=choice(getval('shelf'),['',...array_keys(SHELVES)]);
    $categories=array_column(rows('SELECT * FROM categories ORDER BY category_name'),'category_name','category_id');
    $languages=array_column(rows('SELECT DISTINCT language FROM books ORDER BY language'),'language','language');
    $active=activeFilters($categories);
    $problem='';
    try{$list=books($shelf,true);}
    catch(DomainException $e){$list=[];$problem=$e->getMessage();}
    ?>
    <h1><?=h($active['category']??SHELVES[$shelf]??'Store')?></h1>
    <nav class="tabs" aria-label="Collections">
        <?php foreach([''=>'All books']+SHELVES as $key=>$name): ?>
            <a href="<?=h(storeLink(['shelf'=>$key]))?>" <?=$key===$shelf?'class="active" aria-current="page"':''?>><?=$key==='featured'?'Featured':$name?></a>
        <?php endforeach ?>
    </nav>
    <div class="store">
        <div class="storeSide">
            <button type="button" class="outline filterToggle" aria-expanded="false" aria-controls="filters">Search and filters<?=$active?' ('.count($active).')':''?></button>
            <form class="filters" id="filters">
                <input type="hidden" name="p" value="catalogue">
                <input type="hidden" name="shelf" value="<?=h($shelf)?>">
                <input type="hidden" name="category" value="<?=h(getval('category'))?>">
                <?php field('q','Search','search',getval('q'),false,'placeholder="Title or author"') ?>
                <nav class="categoryNav" aria-label="Categories">
                    <strong>Category</strong>
                    <?php foreach([''=>'All categories']+$categories as $key=>$name): ?>
                        <a href="<?=h(storeLink(['category'=>$key]))?>" <?=(string)$key===getval('category')?'aria-current="true"':''?>><?=h($name)?></a>
                    <?php endforeach ?>
                </nav>
                <?php
                field('language','Language',[''=>'All languages']+$languages,getval('language'),false);
                field('min','Min ETB','number',getval('min'),false,'min=0 step=0.01');
                field('max','Max ETB','number',getval('max'),false,'min=0 step=0.01');
                ?>
                <label class="check"><input type="checkbox" name="stock" value="1" <?=getval('stock')?'checked':''?>> In stock only</label>
                <div class="filterActions"><button>Apply filters</button></div>
            </form>
        </div>
        <section class="results" aria-label="Books">
            <div class="resultBar">
                <p class="count"><?=count($list).(count($list)===1?' book':' books')?></p>
                <?php foreach($active as $key=>$text): ?>
                    <a class="chip" href="<?=h(storeLink([$key=>'']))?>" aria-label="Remove filter: <?=h($text)?>"><?=h($text)?> <span aria-hidden="true">✕</span></a>
                <?php endforeach ?>
                <?php if($active): ?><a class="clearAll" href="?p=catalogue">Clear all</a><?php endif ?>
                <label class="sort">Sort by
                    <select name="sort" form="filters">
                        <?php foreach(SORTS as $key=>$name): ?><option value="<?=$key?>" <?=$key===getval('sort')?'selected':''?>><?=$name?></option><?php endforeach ?>
                    </select>
                </label>
            </div>
            <?php
            if($problem) echo '<p class="alert issue" role="alert">'.h($problem).'</p>';
            else cards($list);
            ?>
        </section>
    </div>
    <?php
}

/* Book page */
// Five stars, rounded to the nearest half.
function stars($rating){
    $halves=(int)round($rating*2);
    $full=intdiv($halves,2);
    $half=$halves%2;
    return '<span class="stars" role="img" aria-label="'.$rating.' out of 5">'.str_repeat('★',$full)
        .($half?'<b>★</b>':'').'<i>'.str_repeat('★',5-$full-$half).'</i></span>';
}

function detail(){
    global $role;
    $id=integer(getval('id'));
    // Name the columns: categories has a description of its own.
    $b=one('SELECT b.*,c.category_name FROM books b JOIN categories c USING(category_id) WHERE book_id=?',[$id]);
    if(!$b){http_response_code(404);fail('Book not found.');}
    $reviews=rows("SELECT rating,review_text,r.created_at AS posted,full_name FROM reviews r JOIN users u ON r.customer_id=u.user_id WHERE book_id=? AND review_status='approved' ORDER BY posted DESC",[$id]);
    $average=$reviews?round(array_sum(array_column($reviews,'rating'))/count($reviews),1):0;
    $countText=count($reviews).(count($reviews)===1?' review':' reviews');
    $longTitle=preg_match('/^.{36}/us',$b['title']);
    ?>
    <a class="back" href="?p=catalogue">← All books</a>
    <section class="bookHero">
        <div class="bookStage"><?=cover($b)?></div>
        <div class="bookInfo">
            <h1 <?=$longTitle?'class="long"':''?>><?=h($b['title'])?></h1>
            <p class="byline"><?=h($b['author'])?></p>
            <?php if($reviews): ?><a class="rating" href="#reviews"><?=stars($average)?> <?=$average?> · <?=$countText?></a><?php endif ?>
            <?php buyArea($b) ?>
        </div>
    </section>
    <section class="bookAbout <?=$b['description']?'':'short'?>">
        <?php if($b['description']): ?>
            <div><h2>About this book</h2><p><?=nl2br(h($b['description']))?></p></div>
        <?php endif ?>
        <dl>
            <div><dt>Category</dt><dd><a href="?p=catalogue&category=<?=$b['category_id']?>"><?=h($b['category_name'])?></a></dd></div>
            <div><dt>Language</dt><dd><?=h($b['language'])?></dd></div>
            <?php if($b['publisher']): ?><div><dt>Publisher</dt><dd><?=h($b['publisher'])?></dd></div><?php endif ?>
        </dl>
    </section>
    <?php
    lookInside($b);
    ?>
    <section class="reviews" id="reviews">
        <div>
            <h2>Reader reviews</h2>
            <?php
            if($reviews) echo '<p class="score"><strong>'.$average.'</strong>'.stars($average).'<small>'.$countText.'</small></p>';
            else echo '<p>No reviews yet.</p>';
            if($role==='guest') echo '<a class="btn outline" href="?p=login&next=book%26id%3D'.$id.'">Sign in to write a review</a>';
            ?>
        </div>
        <div>
            <?php foreach($reviews as $r): ?>
                <article class="review">
                    <?=stars($r['rating'])?>
                    <p><?=nl2br(h($r['review_text']))?></p>
                    <small><?=h($r['full_name'])?>, <?=date('j F Y',strtotime($r['posted']))?></small>
                </article>
            <?php endforeach;
            if($role==='customer'){
                form('review',$id,'stack reviewForm');
                echo '<h3>Write a review</h3>';
                field('rating','Your rating',[5=>'★★★★★',4=>'★★★★',3=>'★★★',2=>'★★',1=>'★']);
                field('review_text','Your review','textarea');
                echo '<button>Submit for approval</button></form>';
            }
            ?>
        </div>
    </section>
    <?php
    moreBooks($b);
}

// Books from the same category, or a mix that starts with them when there are only a few.
function moreBooks($b){
    $others=array_filter(books(),fn($other)=>$other['book_id']!==$b['book_id']);
    $same=array_filter($others,fn($other)=>$other['category_id']===$b['category_id']);
    if(!$others) return;
    $enough=count($same)>=4;
    ?>
    <section class="moreBooks">
        <div class="sectionHead">
            <h2><?=$enough?'More in '.h($b['category_name']):'More books'?></h2>
            <a href="?p=catalogue<?=$enough?'&category='.$b['category_id']:''?>">View all <?=icon('right')?></a>
        </div>
        <?php cards(array_slice($enough?$same:$same+$others,0,6)) ?>
    </section>
    <?php
}

// Price, stock and the right action for the person looking at the book.
function buyArea($b){
    global $role;
    $id=$b['book_id'];
    $stock=$b['quantity_in_stock'];
    echo '<p class="bookPrice">'.money($b['price']).'</p>';
    if($stock) echo '<p class="inStock">'.$stock.($stock===1?' copy':' copies').' in stock</p>';
    else echo '<p class="soldOut"><strong>Out of stock</strong> <a href="?p=contact">Ask about restocking</a></p>';
    if($stock && in_array($role,['guest','customer'])){
        form('add',$id,'buy');
        field('quantity','Quantity','number',1,true,'min="1" max="'.$stock.'"');
        echo '<button>'.icon('bag').($role==='guest'?' Sign in to add to bag':' Add to bag').'</button></form>';
    }
    if($role==='admin') echo '<div class="buy"><a class="btn" href="?p=manage&t=books&edit='.$id.'">Edit book</a><a class="btn outline" href="?p=pdf&id='.$id.'">Manage PDF</a></div>';
    if(in_array($role,['guest','customer'])){
        echo '<div class="saveDetail">';
        wishButton($id,wishlist());
        echo ' Wishlist</div>';
    }
    $format='Print edition · No PDF currently available';
    if(isDemoPdf($id)) $format='Demo PDF only · The Night Shelf';
    elseif(is_file(bookFile($id))) $format='PDF included after payment approval';
    echo '<p class="bookFormat">'.icon('books').' '.$format.'</p>';
}
