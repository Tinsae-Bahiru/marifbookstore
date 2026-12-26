<?php
// Optional local demo. Existing digital editions are never replaced.
if(PHP_SAPI !== 'cli') exit;
require __DIR__.'/app/db.php';
require __DIR__.'/app/storage.php';
require __DIR__.'/app/library.php';

umask(0077);
$sample = file_get_contents(__DIR__.'/tests/The-Night-Shelf.pdf');
if(!$sample || !str_starts_with($sample, '%PDF-')) throw new RuntimeException('Sample PDF missing.');

$added = 0;
$books = rows('SELECT book_id FROM books ORDER BY book_id');
foreach($books as $book){
    $path = bookFile($book['book_id']);
    if(is_file($path)) continue;
    $out = fopen($path, 'xb');
    if(!$out) throw new RuntimeException("Could not create $path");
    $written = fwrite($out, $sample);
    fclose($out);
    if($written !== strlen($sample)){
        unlink($path);
        throw new RuntimeException("Could not finish writing $path");
    }
    $added++;
}
echo 'Catalogue titles: '.count($books).". Added demo PDFs: $added. Preserved existing files: ".(count($books)-$added).".\n";
