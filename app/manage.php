<?php
// Only entries in this map can be used as table or column names by the editor.
const EDITORS=[
    'books'=>['book_id','Book',[
        'title'=>255,'author'=>150,'publisher'=>150,'category_id'=>'categories','language'=>60,'description'=>'textarea',
        'price'=>'price','quantity_in_stock'=>'number','cover_image'=>255,'is_new_arrival'=>'flag','is_bestseller'=>'flag'
    ]],
    'categories'=>['category_id','Category',['category_name'=>100,'description'=>'textarea']],
    'announcements'=>['announcement_id','Announcement',['title'=>200,'content'=>'textarea','announcement_type'=>['general','new_arrival','offer','discount'],'is_published'=>'flag']],
    'book_recommendations'=>['recommendation_id','Recommendation',['book_id'=>'books','recommendation_type'=>['featured','bestseller','staff_pick'],'display_order'=>'number','is_active'=>'flag']],
    'users'=>['user_id','User',['full_name'=>120,'email'=>'email','phone'=>30,'role'=>['customer','staff','admin'],'password'=>'password']]
];
const OPTIONAL=['publisher','description','cover_image','phone'];
function editorAction($action){
    global $uid;
    requireRole('admin');
    $table=choice(post('table'),array_keys(EDITORS));
    [$pk,,$fields]=EDITORS[$table];
    $id=integer(post('id'),0);
    if($id && !one("SELECT $pk FROM $table WHERE $pk=?",[$id])) fail('Record no longer exists.');
    if($table==='users' && $id===$uid && ($action==='delete'||post('role')!=='admin')) fail('You cannot remove your own administrator access.');
    if($action==='delete'){
        query("DELETE FROM $table WHERE $pk=?",[$id]);
        go("manage&t=$table",'Record deleted.');
    }
    $pdf=null;
    if($table==='books' && ($_FILES['pdf']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
        $pdf=checkPdf();
    }
    $values=[];
    foreach($fields as $key=>$type){
        if($key==='password'){
            if(!$id || ($_POST['password']??'')!=='') $values['password_hash']=newPassword();
            continue;
        }
        $raw=post($key,is_int($type)?$type:8000,!in_array($key,OPTIONAL,true));
        $values[$key]=match(true){
            is_array($type)=>choice($raw,$type),
            $type==='number'=>integer($raw,0),
            $type==='flag'=>integer($raw,0,1),
            $type==='price'=>decimal($raw),
            $type==='books'||$type==='categories'=>integer($raw),
            $key==='email'=>emailField(),
            $key==='phone'=>phoneField(),
            default=>$raw===''?null:$raw
        };
        if($key==='cover_image' && $raw!=='' && !preg_match('~^covers/[a-zA-Z0-9_-]+\.(png|jpg|jpeg|webp|svg)$~iD',$raw)
            && !(filter_var($raw,FILTER_VALIDATE_URL)&&str_starts_with($raw,'https://'))) fail('Use an HTTPS cover URL or a file such as covers/1.svg.');
    }
    if(!$id && in_array($table,['announcements','book_recommendations'],true)) $values['created_by']=$uid;
    $columns=implode(',',array_keys($values));
    if($id){
        $assignments=implode('=?,',array_keys($values)).'=?';
        transaction(function() use($table,$pk,$id,$assignments,$values,$pdf){
            if($table==='books'){
                $current=one('SELECT quantity_in_stock FROM books WHERE book_id=? FOR UPDATE',[$id]);
                if(!$current || (int)$current['quantity_in_stock']!==integer(post('original_stock'),0)){
                    fail('Stock changed while you were editing. Check the refreshed quantity and retry.');
                }
            }
            query("UPDATE $table SET $assignments WHERE $pk=?",[...array_values($values),$id]);
            if($pdf) storePdf($pdf,bookFile($id));
        });
    }else{
        $marks=implode(',',array_fill(0,count($values),'?'));
        transaction(function() use($table,$columns,$marks,$values,$pdf){
            query("INSERT INTO $table ($columns) VALUES ($marks)",array_values($values));
            if($pdf) storePdf($pdf,bookFile(db()->lastInsertId()));
        });
    }
    go("manage&t=$table",'Changes saved.');
}
function manage(){
    requireRole('admin');
    $table=choice(getval('t'),array_keys(EDITORS));
    [$pk,$name,$fields]=EDITORS[$table];
    dashboardNav();
    if(isset($_GET['edit'])){
        $id=integer(getval('edit'),0);
        $record=$id?one("SELECT * FROM $table WHERE $pk=?",[$id]):[];
        if($id&&!$record) fail('Record not found.');
        echo '<section class="panel narrow"><h2>'.($id?'Edit':'Add').' '.strtolower($name).'</h2>';
        form('save',$id,'stack');
        if($table==='books' && $id) echo '<input type="hidden" name="original_stock" value="'.$record['quantity_in_stock'].'">';
        echo '<input type="hidden" name="table" value="'.$table.'">';
        foreach($fields as $key=>$type){
            $caption=match($key){'book_id'=>'Book','category_id'=>'Category','cover_image'=>'Cover image (HTTPS URL or covers/filename.jpg)','price'=>'Price (ETB)','password'=>$id?'New password (leave blank to keep current)':'Password (8+ characters)',default=>label($key)};
            $required=!in_array($key,OPTIONAL,true)&&!($key==='password'&&$id);
            $attrs='';
            if(is_int($type)){$attrs="maxlength=$type";$type='text';}
            elseif(is_array($type)) $type=options($type);
            elseif($type==='flag') $type=['No','Yes'];
            elseif($type==='books') $type=array_column(rows('SELECT book_id,title FROM books ORDER BY title'),'title','book_id');
            elseif($type==='categories') $type=array_column(rows('SELECT * FROM categories ORDER BY category_name'),'category_name','category_id');
            elseif($type==='price'){$type='number';$attrs='min="0" step="0.01"';}
            elseif($type==='number') $attrs='min="0"';
            field($key,$caption,$type,$record[$key]??($key==='is_active'?1:($type==='number'?0:'')),$required,$attrs);
        }
        if($table==='books'){
            echo '<strong>Digital edition (optional)</strong>';
            if($id && is_file(bookFile($id))) echo '<small>Leave blank to keep the current PDF.</small>';
            pdfInput(false);
        }
        echo '<div class="row"><button>Save changes</button><a href="?p=manage&t='.$table.'">Cancel</a></div></form></section>';
        return;
    }
    echo '<div class="sectionHead"><h2>'.label($table).'</h2><a class="btn" href="?p=manage&t='.$table.'&edit=0">+ Add '.strtolower($name).'</a></div>';
    $sql=match($table){
        'books'=>'SELECT book_id,title,author,price,quantity_in_stock,cover_image FROM books',
        'categories'=>'SELECT * FROM categories',
        'announcements'=>'SELECT announcement_id,title,announcement_type,is_published FROM announcements',
        'book_recommendations'=>'SELECT recommendation_id,title,recommendation_type,display_order,is_active FROM book_recommendations JOIN books USING(book_id)',
        'users'=>'SELECT user_id,full_name,email,phone,role FROM users'
    };
    dataTable(rows("$sql ORDER BY $pk DESC"),$table);
}
function dataTable($data,$table=null){
    if(!$data){echo '<p>No records yet.</p>';return;}
    if($table==='books'){
        echo '<label class="tableSearch">Find a book<input type="search" id="bookSearch" placeholder="Search title or author…"></label>';
    }
    echo '<div class="scroll"><table><thead><tr>';
    foreach(array_keys($data[0]) as $col){
        if($col==='cover_image') continue;
        $caption=['quantity_in_stock'=>'Stock','book_id'=>'ID','price'=>'Price (ETB)'][$col]??label($col);
        echo '<th>'.h($caption).'</th>';
    }
    if($table==='books') echo '<th>Digital edition</th>';
    if($table) echo '<th>Actions</th>';
    echo '</tr></thead><tbody>';
    foreach($data as $record){
        echo '<tr>';
        foreach($record as $key=>$v){
            if($key==='cover_image') continue;
            echo '<td>';
            if($table==='books' && $key==='title') echo '<div class="titleCell">'.cover($record).'<strong>'.h($v).'</strong></div>';
            else echo h(str_starts_with($key,'is_')?($v?'Yes':'No'):$v);
            echo '</td>';
        }
        if($table){
            $id=$record[EDITORS[$table][0]];
            if($table==='books'){
                $action=is_file(bookFile($id))?'Manage PDF':'Upload PDF';
                if(isDemoPdf($id)) $action='Replace demo';
                echo '<td><a class="pdfLink" href="?p=pdf&id='.$id.'">'.icon('upload').$action.'</a></td>';
            }
            echo '<td><div class="row"><a href="?p=manage&t='.$table.'&edit='.$id.'">Edit</a>';
            form('delete',$id,'confirm');
            echo '<input type="hidden" name="table" value="'.$table.'"><button class="link danger">Delete</button></form></div></td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}
