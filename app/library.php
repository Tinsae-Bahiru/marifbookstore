<?php
// The catalogue uses one PDF per book. Access comes from the existing orders.
function bookFile($bookId){
    return privateFile("book-$bookId.pdf");
}

// Sample pages of each book, visible to everyone. The full PDF stays private.
const PREVIEW_PAGES=8;
function previewFile($id,$n){
    return privateFile("preview-$id-$n.jpg");
}

function servePreview(){
    $n=integer(getval('n'));
    $file=previewFile(integer(getval('id')),$n);
    if($n<1 || $n>PREVIEW_PAGES || !is_file($file)){http_response_code(404);exit;}
    header('Content-Type: image/jpeg');
    header('Cache-Control: public, max-age=3600');
    readfile($file);
    exit;
}

// The images come from the admin's browser, so check them like any other upload.
function savePreviews($id){
    foreach(range(1,PREVIEW_PAGES) as $n){
        $path=previewFile($id,$n);
        if(is_file($path)) unlink($path);
        $upload=$_FILES["preview$n"]??[];
        if(($upload['error']??1)!==UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name']) || $upload['size']>1024*1024) continue;
        $info=@getimagesize($upload['tmp_name']);
        if(!$info || $info[2]!==IMAGETYPE_JPEG || $info[0]>1000 || $info[1]>2500) continue;
        move_uploaded_file($upload['tmp_name'],$path);
    }
}

function previewUrl($id,$n){
    // The file time makes browsers load the new pages after a PDF is replaced.
    return "?p=preview&id=$id&n=$n&v=".filemtime(previewFile($id,$n));
}

function previewPages($id){
    return array_values(array_filter(range(1,PREVIEW_PAGES),fn($n)=>is_file(previewFile($id,$n))));
}

function lookInside($b){
    $id=$b['book_id'];
    $pages=previewPages($id);
    if(!$pages) return;
    $count=count($pages);
    ?>
    <section class="inside">
        <div>
            <h2>Look inside</h2>
            <p>Read <?=$count===1?'one page':"$count pages"?> of this book.
                <?=isDemoPdf($id)?'Only a demo file can be downloaded for now.':'You get the full book after your payment is approved.'?></p>
            <a class="btn" href="<?=h(previewUrl($id,$pages[0]))?>" data-open-book>Open the book</a>
        </div>
        <div class="spread">
            <?php foreach(array_slice($pages,0,2) as $i=>$n): ?>
                <a href="<?=h(previewUrl($id,$n))?>" data-open-book aria-label="Open the book"><img src="<?=h(previewUrl($id,$n))?>" alt="Sample page <?=$i+1?> of <?=h($b['title'])?>"></a>
            <?php endforeach ?>
        </div>
    </section>
    <dialog class="reader" aria-label="Sample of <?=h($b['title'])?>" data-pages="<?=h(json_encode(array_map(fn($n)=>previewUrl($id,$n),$pages)))?>">
        <button type="button" class="plain readerClose" data-close aria-label="Close">✕</button>
        <button type="button" class="plain turn" data-turn="-1" aria-label="Previous page"><?=icon('left')?></button>
        <div class="stage"><div class="flipbook"></div></div>
        <button type="button" class="plain turn" data-turn="1" aria-label="Next page"><?=icon('right')?></button>
        <p class="readerCount" aria-live="polite"></p>
        <div class="lastPage">
            <h2>End of the sample</h2>
            <p>Get the full book to keep reading.</p>
            <button type="button" data-close>Back to the book</button>
        </div>
    </dialog>
    <?php
}

function isDemoPdf($id){
    $file=bookFile($id);
    $sample=__DIR__.'/../tests/The-Night-Shelf.pdf';
    return is_file($file) && is_file($sample) && filesize($file)===filesize($sample)
        && hash_file('sha256',$file)===hash_file('sha256',$sample);
}

function purchasedBooks($customerId){
    return rows("SELECT b.*, paid.purchased FROM books b JOIN (
        SELECT i.book_id, MAX(o.order_date) AS purchased
        FROM orders o JOIN order_items i USING(order_id)
        WHERE o.customer_id=? AND o.order_status IN ('confirmed','completed')
        GROUP BY i.book_id
    ) paid USING(book_id) ORDER BY paid.purchased DESC, b.title",[$customerId]);
}

function pdfInput($required=true){
    ?>
    <label>Book file
        <input type="file" name="pdf" accept="application/pdf,.pdf" <?=$required?'required':''?>>
        <small>PDF · Up to 25 MB</small>
    </label>
    <?php
}

function checkPdf(){
    $upload=$_FILES['pdf']??[];
    if(($upload['error']??1)!==UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name']) || $upload['size']>25*1024*1024){
        fail('Choose a PDF up to 25 MB.');
    }
    $file=$upload['tmp_name'];
    $start=file_get_contents($file,false,null,0,8);
    $end=file_get_contents($file,false,null,max(0,$upload['size']-1024));
    if(!str_starts_with($start,'%PDF-') || !str_contains($end,'%%EOF')){
        fail('Choose a valid PDF file.');
    }
    return $file;
}

function storePdf($tmp,$path){
    if(!move_uploaded_file($tmp,$path)) fail('Could not save this PDF. Please try again.');
    // A new store PDF also replaces its sample pages, from this page or the book editor.
    if(preg_match('~/book-(\d+)\.pdf$~D',$path,$match)) savePreviews($match[1]);
}

function pdfPage(){
    requireRole('admin');
    $id=integer(getval('id'));
    $book=one('SELECT * FROM books WHERE book_id=?',[$id]);
    if(!$book) fail('Book not found.');
    $available=is_file(bookFile($id));
    $pages=previewPages($id);
    ?>
    <a class="back" href="?p=manage&t=books">← All books</a>
    <section class="panel pdfPanel">
        <div class="bookLine"><?=cover($book)?>
            <div><h2><?=h($book['title'])?></h2><p><?=h($book['author'])?></p><a href="?p=book&id=<?=$id?>">View book page</a></div>
        </div>
        <?php if(isDemoPdf($id)): ?><p class="tag waiting">Demo file · The Night Shelf. Replace this with the digital edition of this title.</p><?php endif ?>
        <?php if($available): ?><p><a class="pdfLink" href="?p=download&id=<?=$id?>"><?=icon('download')?>Download current PDF</a></p><?php endif ?>
        <?php form('book_pdf',$id,'stack'); pdfInput() ?>
        <small>Everyone with an approved or completed order for this title gets access, including past customers.</small>
        <button><?=icon('upload')?> <?=$available?'Replace PDF':'Publish PDF'?></button>
        </form>
        <h3>Sample pages</h3>
        <?php if($pages): ?>
            <div class="spread">
                <?php foreach($pages as $n): ?><img src="<?=h(previewUrl($id,$n))?>" alt="Sample page <?=$n?>"><?php endforeach ?>
            </div>
        <?php endif ?>
        <p><?=$pages?'Shown to everyone on the book page. Replacing the PDF makes new ones.':'None yet. They are made from the PDF when you publish it here.'?></p>
    </section>
    <?php
}

function personalFolder(){
    global $uid;
    return privateFile("library-$uid");
}

function addPersonalBook(){
    requireRole('customer');
    $title=post('title',120);
    $tmp=checkPdf();
    $folder=personalFolder();
    if(!is_dir($folder) && !mkdir($folder,0700)) fail('Unable to create your library.');
    $key=bin2hex(random_bytes(12));
    storePdf($tmp,"$folder/$key.pdf");
    if(file_put_contents("$folder/$key.txt",$title)===false) fail('Could not save the title.');
    go('dashboard&tab=library','Added to your private library.');
}

function personalPath($key){
    requireRole('customer');
    if(!preg_match('/^[a-f0-9]{24}$/D',$key)) fail('Invalid book.');
    return personalFolder().'/'.$key;
}

function removePersonalBook(){
    $path=personalPath(post('key'));
    if(!is_file($path.'.txt') || !is_file($path.'.pdf')) fail('Book not found.');
    if(!unlink($path.'.pdf') || !unlink($path.'.txt')) fail('Unable to remove the book.');
    go('dashboard&tab=library','Removed from your private library.');
}

function downloadBook(){
    global $role,$uid;
    requireRole('customer','admin');
    if(isset($_GET['personal'])){
        $base=personalPath(getval('personal'));
        $file=$base.'.pdf';
        $title=is_file($base.'.txt')?file_get_contents($base.'.txt'):'Book';
    }else{
        $id=integer(getval('id'));
        // Always check the current order status, even for a saved link.
        if($role==='customer' && !in_array($id,array_column(purchasedBooks($uid),'book_id'),true)){
            http_response_code(403);
            fail('An approved purchase is required to download this book.');
        }
        $file=bookFile($id);
        $title=one('SELECT title FROM books WHERE book_id=?',[$id])['title']??'Book';
        if(isDemoPdf($id)) $title='The Night Shelf - Demo';
    }
    if(!is_file($file)){
        http_response_code(404);
        fail('This PDF is not available yet.');
    }
    session_write_close();
    header('Content-Type: application/pdf');
    header('Cache-Control: private, no-store');
    header('Content-Length: '.filesize($file));
    header("Content-Disposition: attachment; filename=book.pdf; filename*=UTF-8''".rawurlencode($title).'.pdf');
    readfile($file);
    exit;
}

function downloadLink($id){
    if(is_file(bookFile($id))){
        $label=isDemoPdf($id)?'Download PDF · Demo':'Download PDF';
        echo '<a class="btn compact" href="?p=download&id='.$id.'">'.icon('download').' '.$label.'</a>';
    }else{
        echo '<span class="tag waiting">PDF not uploaded</span>';
    }
}

function libraryBooks($books){
    if(!$books){
        echo '<section class="libraryWelcome"><div><h3>No books yet</h3><p>Books appear here after payment approval. Look for the PDF label on titles you want to download.</p><a class="btn compact" href="?p=catalogue">Browse books</a></div></section>';
        return;
    }
    echo '<div class="libraryGrid">';
    foreach($books as $b){
        ?>
        <article class="panel bookLine">
            <a href="?p=book&id=<?=$b['book_id']?>"><?=cover($b)?></a>
            <div><h3><?=h($b['title'])?></h3><p><?=h($b['author'])?></p>
                <?php downloadLink($b['book_id']) ?>
                <?php if(isDemoPdf($b['book_id'])): ?><small>Sample story · The Night Shelf</small><?php endif ?>
            </div>
        </article>
        <?php
    }
    echo '</div>';
}

function libraryPage(){
    global $uid;
    requireRole('customer');
    ?>
    <div class="sectionHead"><h2>Purchased books</h2>
        <button class="compact" data-open="personalUpload"><?=icon('upload')?> Upload a book</button>
    </div>
    <dialog id="personalUpload">
        <div class="sectionHead"><h3>Upload a private book</h3><button class="plain" data-close aria-label="Close">✕</button></div>
        <p>Only you can access this copy.</p>
        <?php form('personal_pdf',null,'stack'); field('title','Book title','text','',true,'maxlength="120"'); pdfInput() ?>
        <button>Save to My Library</button></form>
    </dialog>
    <?php
    libraryBooks(purchasedBooks($uid));
    $files=glob(personalFolder().'/*.txt');
    if(!$files) return;
    echo '<h2>Private uploads</h2>';
    foreach($files as $file){
        $key=basename($file,'.txt');
        ?>
        <div class="panel personal">
            <?=icon('books')?><strong><?=h(file_get_contents($file))?></strong>
            <a href="?p=download&personal=<?=h($key)?>">Download PDF</a>
            <?php form('remove_personal',null,'removePersonal') ?>
            <input type="hidden" name="key" value="<?=h($key)?>">
            <button class="link danger">Remove</button></form>
        </div>
        <?php
    }
}
