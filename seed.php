<?php
if(PHP_SAPI!=='cli') exit;
require __DIR__.'/app/db.php';
$password=getenv('MARUF_DEMO_PASSWORD') ?: bin2hex(random_bytes(9));
if(strlen($password)<10 || strlen($password)>72) exit("Use a 10–72 byte demo password.\n");
transaction(function() use($password){
    foreach(['users','categories','books'] as $table)
        if(one("SELECT 1 FROM $table LIMIT 1")) throw new RuntimeException('Seed requires an empty schema.');
    foreach(['admin'=>'Maruf Admin','staff'=>'Sara Alemu','customer'=>'Hana Bekele','reader'=>'Yonas Tesfaye'] as $key=>$name){
        query('INSERT INTO users(full_name,email,password_hash,role) VALUES(?,?,?,?)',
            [$name,"$key@maruf.test",password_hash($password,PASSWORD_DEFAULT),$key==='reader'?'customer':$key]);
        $users[$key]=db()->lastInsertId();
    }
    foreach(['Historical fiction','Literary fiction','Classics','Memoir','Philosophy','Poetry','Adventure','Short stories'] as $category){
        query('INSERT INTO categories(category_name) VALUES(?)',[$category]);
        $cats[] = db()->lastInsertId();
    }
    $books=[
        ['The Shadow King','Maaza Mengiste','W. W. Norton',0,780,'In 1935 Ethiopia, Hirut finds her own place among the women resisting the Italian invasion. A novel about memory, courage and the stories that survive a war.'],
        ['Things Fall Apart','Chinua Achebe','Heinemann',2,490,'Okonkwo has built a life around strength and reputation. As the village of Umuofia changes, his convictions come under pressure.'],
        ['The Beautiful Things That Heaven Bears','Dinaw Mengestu','Riverhead Books',1,620,'An Ethiopian shopkeeper in Washington, DC, watches his neighborhood change while a new friendship draws him out of isolation.'],
        ['Pride and Prejudice','Jane Austen','Penguin Classics',2,380,'Elizabeth Bennet meets the reserved Mr Darcy in this sharp comedy of manners, marriage and mistaken impressions.'],
        ['Born a Crime','Trevor Noah','Spiegel & Grau',3,850,'Stories of growing up in South Africa, told with humor and a deep appreciation for an extraordinary mother.'],
        ['Fikir Eske Mekabir','Haddis Alemayehu','Addis Ababa Press',2,520,'An Amharic classic about love, family and social divisions in Ethiopia.'],
        ['Beneath the Lion’s Gaze','Maaza Mengiste','W. W. Norton',0,710,'A family in Addis Ababa faces divided loyalties as revolution transforms their city.'],
        ['The Prophet','Kahlil Gibran','Knopf',5,310,'Poetic reflections on work, freedom, love and the lives we build together.'],
        ['Meditations','Marcus Aurelius','Penguin Classics',4,420,'Private reflections on attention, responsibility and how to live with uncertainty.'],
        ['The Call of the Wild','Jack London','Macmillan',6,350,'A dog named Buck journeys north and learns the rules of survival in the Yukon.'],
        ['The Thing Around Your Neck','Chimamanda Ngozi Adichie','Knopf',7,590,'Twelve short stories about family, distance and the lives people imagine for one another.'],
        ['Oromay','Bealu Girma','Addis Ababa Press',1,480,'A journalist navigates conflict, political pressure and love in this Amharic novel.'],
        ['The Great Gatsby','F. Scott Fitzgerald','Scribner',2,390,'A stranger’s lavish parties hide an old longing on the shores of Long Island.'],
        ['Jane Eyre','Charlotte Brontë','Penguin Classics',2,470,'A young governess seeks independence and discovers a secret at Thornfield Hall.'],
        ['The Souls of Black Folk','W. E. B. Du Bois','Penguin Classics',4,510,'Essays weaving history, personal memory and cultural criticism.'],
        ['A Tale of Two Cities','Charles Dickens','Penguin Classics',0,460,'Lives in London and Paris become intertwined during the French Revolution.'],
        ['The Time Machine','H. G. Wells','Penguin Classics',6,340,'An inventor journeys into a distant future and finds a divided world.'],
        ['My Life and Ethiopia’s Progress','Haile Selassie I','Oxford University Press',3,950,'Autobiographical recollections of a life in Ethiopian leadership.']
    ];
    foreach($books as $i=>[$title,$author,$publisher,$cat,$price,$description]){
        $best=in_array($i,[0,1,4,5,8,11]);
        query('INSERT INTO books(category_id,title,author,publisher,description,price,language,quantity_in_stock,cover_image,is_new_arrival,is_bestseller) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
            [$cats[$cat],$title,$author,$publisher,$description,$price,in_array($i,[5,11])?'Amharic':'English',$i===14?0:5+$i,'covers/'.($i+1).'.svg',(int)in_array($i,[0,2,6,7,9,10]),(int)$best]);
        $id=db()->lastInsertId();
        foreach(['featured'=>[0,1,2,3,4,5],'staff_pick'=>[6,11,10,8,12,17]] as $type=>$list){
            if(in_array($i,$list)) query('INSERT INTO book_recommendations(book_id,recommendation_type,display_order,created_by) VALUES(?,?,?,?)',[$id,$type,array_search($i,$list),$users['admin']]);
        }
        if($i<8){
            foreach(['reader'=>'I kept thinking about this book long after the last page.','customer'=>'A memorable read for our book group.'] as $reader=>$comment)
                query("INSERT INTO reviews(book_id,customer_id,rating,review_text,review_status) VALUES(?,?,?,?,'approved')",[$id,$users[$reader],$reader==='reader'?5:4+$i%2,$comment]);
        }
    }
    query("INSERT INTO announcements(title,content,announcement_type,is_published,created_by) VALUES(?,?,'new_arrival',1,?)",
        ['New on our shelves','Explore the latest arrivals, including novels by Maaza Mengiste and Dinaw Mengestu.',$users['admin']]);
});
echo "Local demo accounts: admin@maruf.test, staff@maruf.test, customer@maruf.test, reader@maruf.test\nShared demo password: $password\n";
