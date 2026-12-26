<?php
// The catalogue uses one PDF per book. Access comes from the existing orders.
function bookFile($bookId){
    return privateFile("book-$bookId.pdf");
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
}

function pdfPage(){
    requireRole('admin');
    $id=integer(getval('id'));
    $book=one('SELECT * FROM books WHERE book_id=?',[$id]);
    if(!$book) fail('Book not found.');
    $available=is_file(bookFile($id));
    ?>
    <a class="back" href="?p=manage&t=books">← All books</a>
    <section class="panel narrow">
        <div class="bookLine"><?=cover($book)?>
            <div><h2><?=h($book['title'])?></h2><p><?=h($book['author'])?></p></div>
        </div>
        <p>Everyone with an approved or completed order for this title will have access, including past customers.</p>
        <?php if(isDemoPdf($id)): ?><p class="tag waiting">Demo file · The Night Shelf. Replace this with the digital edition of this title.</p><?php endif ?>
        <?php if($available): ?><p><a href="?p=download&id=<?=$id?>">Download current PDF</a></p><?php endif ?>
        <?php form('book_pdf',$id,'stack'); pdfInput() ?>
        <button><?=icon('upload')?> <?=$available?'Replace PDF':'Publish PDF'?></button>
        </form>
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
