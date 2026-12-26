<?php
function metric($url,$icon,$label,$value){
    ?>
    <a class="metric" href="?p=<?=h($url)?>">
        <div><small><?=h($label)?></small><strong><?=h($value)?></strong></div>
    </a>
    <?php
}

function storeOverview(){
    global $role;
    $orders=one("SELECT COUNT(*) AS total, SUM(order_status='pending') AS pending,
        SUM(CASE WHEN order_status IN ('confirmed','completed') THEN total_amount ELSE 0 END) AS paid
        FROM orders");
    $requests=one("SELECT COUNT(*) AS n FROM book_requests WHERE request_status IN ('new','in_progress')");
    echo '<div class="metrics">';
    if($role==='admin') metric('dashboard&tab=reports','reports','Approved sales',money($orders['paid']??0));
    metric('dashboard&tab=orders','bag','All orders',$orders['total']);
    metric('dashboard&tab=orders','clock','Pending orders',$orders['pending']??0);
    metric('dashboard&tab=requests','reviews','Open requests',$requests['n']);
    echo '</div>';
    if($role==='admin'){
        echo '<div class="charts">';
        salesChart();
        inventoryChart();
        echo '</div>';
        $pending=one("SELECT COUNT(*) n FROM reviews WHERE review_status='pending'");
        if($pending['n']) echo '<a href="?p=dashboard&tab=reviews" class="task">'.icon('reviews').'<span>Pending reviews · '.$pending['n'].'</span> Moderate →</a>';
        $missing=rows("SELECT DISTINCT b.book_id,b.title FROM orders o
            JOIN order_items i USING(order_id) JOIN books b USING(book_id)
            WHERE o.order_status IN ('confirmed','completed')");
        foreach($missing as $b){
            if(!is_file(bookFile($b['book_id']))){
                echo '<a class="task" href="?p=pdf&id='.$b['book_id'].'">'.icon('upload').'<span>Purchased without a PDF · <strong>'.h($b['title']).'</strong></span> Upload PDF →</a>';
            }
        }
    }
}

function salesChart(){
    // Group approved purchases by the day the order was placed.
    $days=getval('days')==='14'?14:7;
    $today=one('SELECT CURDATE() AS day')['day'];
    $sales=rows("SELECT DATE(order_date) AS day,SUM(total_amount) AS amount
        FROM orders WHERE order_status IN ('confirmed','completed')
        AND order_date >= CURDATE() - INTERVAL 13 DAY GROUP BY DATE(order_date)");
    $amounts=array_column($sales,'amount','day');
    $series=[];
    for($i=$days-1;$i>=0;$i--){
        $day=date('Y-m-d',strtotime("$today -$i days"));
        $series[$day]=$amounts[$day]??0;
    }
    $peak=max(1,max($series));
    ?>
    <section class="panel chart">
        <div class="chartTitle"><h3>Sales by order date</h3>
            <div class="range">
                <?php foreach([7,14] as $n): ?>
                    <a href="?p=dashboard&days=<?=$n?>" class="<?=$days===$n?'active':''?>"><?=$n?>d</a>
                <?php endforeach ?>
            </div>
        </div>
        <small><?=money(array_sum($series))?> · Approved orders in the last <?=$days?> days</small>
        <div class="bars">
            <?php foreach($series as $day=>$value):
                $height=round(100*$value/$peak,2);
                $tip=date('M j',strtotime($day)).' · '.money($value); ?>
                <div class="bar" tabindex="0" aria-label="<?=h($tip)?>" data-tip="<?=h($tip)?>">
                    <svg viewBox="0 0 40 104" preserveAspectRatio="none" aria-hidden="true">
                        <rect x="1" width="38" y="<?=102-$height?>" height="<?=$height?>" rx="4"/>
                    </svg>
                    <small><?=date($days===7?'D':'j',strtotime($day))?></small>
                </div>
            <?php endforeach ?>
        </div>
    </section>
    <?php
}

function inventoryChart(){
    $groups=rows('SELECT category_name, SUM(quantity_in_stock) AS copies
        FROM books JOIN categories USING(category_id) GROUP BY category_id,category_name ORDER BY copies DESC,category_name');
    $total=array_sum(array_column($groups,'copies'));
    if(count($groups)>4){
        $groups=array_slice($groups,0,4);
        $groups[]=['category_name'=>'Other','copies'=>$total-array_sum(array_column($groups,'copies'))];
    }
    ?>
    <section class="panel chart">
        <h3>Stock by category</h3>
        <small>Available copies across all titles</small>
        <div class="stock">
            <div class="ring">
                <svg viewBox="0 0 100 100" aria-hidden="true">
                    <circle cx="50" cy="50" r="42" stroke="var(--line)"/>
                    <?php $offset=0;
                    foreach($groups as $i=>$group):
                        $share=$group['copies']*100/max(1,$total); ?>
                        <circle cx="50" cy="50" r="42" class="slice<?=$i?>" pathLength="100"
                            stroke-dasharray="<?=max(0,$share-.55)?> 100" stroke-dashoffset="<?=-$offset?>"/>
                    <?php $offset+=$share; endforeach ?>
                </svg>
                <div><strong><?=$total?></strong><small>Copies</small></div>
            </div>
            <div class="legend">
                <?php foreach($groups as $i=>$group): ?>
                    <div><i class="slice<?=$i?>"></i><?=h($group['category_name'])?><b><?=$group['copies']?></b></div>
                <?php endforeach ?>
            </div>
        </div>
    </section>
    <?php
}
