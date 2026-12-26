<?php
// Only remember a profile image URL received in a verified Google identity token.
function googlePhoto($claims){
    $url=$claims['picture']??'';
    if(!is_string($url) || !preg_match('~^https://[a-z0-9.-]+\.googleusercontent\.com/~i',$url)) return '';
    return $url;
}

function saveGooglePhoto($id,$url){
    if($url!=='') file_put_contents(privateFile("google-photo-$id.txt"),$url,LOCK_EX);
}

function avatar($account){
    $id=$account['user_id'];
    preg_match('/^\X/u',trim($account['full_name']),$letter);
    $photo=privateFile("avatar-$id");
    $google=privateFile("google-photo-$id.txt");
    $url='';
    if(is_file($photo)) $url='?p=avatar&v='.filemtime($photo);
    elseif(is_file($google)) $url=file_get_contents($google);
    $image=$url!==''?'<img src="'.h($url).'" alt="" referrerpolicy="no-referrer">':'';
    return '<span class="avatar">'.h($letter[0]??'?').$image.'</span>';
}

function serveAvatar(){
    global $uid;
    requireRole('customer','staff','admin');
    $file=privateFile("avatar-$uid");
    if(!is_file($file)){http_response_code(404);exit;}
    header('Cache-Control: private, no-store');
    header('Content-Type: '.getimagesize($file)['mime']);
    readfile($file);
    exit;
}

function updatePhoto(){
    global $uid;
    requireRole('customer','staff','admin');
    $path=privateFile("avatar-$uid");
    if(isset($_POST['remove'])){
        if(is_file($path)) unlink($path);
    }else{
        $photo=$_FILES['photo']??[];
        if(($photo['error']??1)!==UPLOAD_ERR_OK || $photo['size']>2097152 || !is_uploaded_file($photo['tmp_name'])){
            fail('Select a profile photo up to 2 MB.');
        }
        $info=@getimagesize($photo['tmp_name']);
        if(!$info || !in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true) || $info[0]*$info[1]>24000000){
            fail('Choose a JPG, PNG or WebP photo.');
        }
        if(!move_uploaded_file($photo['tmp_name'],$path)) fail('Photo could not be saved.');
    }
    go('dashboard&tab=profile','Profile photo updated.');
}

function profilePage($user){
    $uploaded=is_file(privateFile('avatar-'.$user['user_id']));
    ?>
    <div class="profile">
        <section class="panel detailsPanel">
            <div class="profileBanner"></div>
            <?php form('photo',null,'photoForm') ?>
                <?=avatar($user)?>
                <div class="photoActions">
                    <label class="filePick" title="JPG, PNG or WebP up to 2 MB"><?=icon('camera')?> Change photo
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required>
                    </label>
                    <button class="compact" hidden>Save photo</button>
                    <?php if($uploaded): ?><button class="link" name="remove" formnovalidate>Remove</button><?php endif ?>
                </div>
            </form>
            <div class="profileName"><h2><?=h($user['full_name'])?></h2><span class="tag"><?=label($user['role'])?></span></div>
            <small><?=h($user['email'])?></small>
            <hr>
            <h3>Personal details</h3>
            <?php form('profile',null,'stack');
            field('full_name','Full name','text',$user['full_name'],true,'autocomplete="name"');
            field('phone','Phone','tel',$user['phone'],false,'autocomplete="tel" placeholder="Add a phone number"');
            ?>
            <button>Save changes</button></form>
        </section>
        <section class="panel security">
            <div class="securityTitle"><span class="iconBox"><?=icon('lock')?></span><h3>Account security</h3></div>
            <?php if(!empty($_SESSION['google_login'])): ?>
                <p>Signed in with Google. Manage your password in your Google account.</p>
                <a class="btn outline" href="https://myaccount.google.com/security" target="_blank" rel="noopener">Google security settings ↗</a>
            <?php else: ?>
                <p>Use at least 8 characters for your new password.</p>
                <?php form('password',null,'stack');
                field('current_password','Current password','password','',true,'autocomplete="current-password"');
                field('password','New password','password','',true,'minlength="8" autocomplete="new-password"'); ?>
                <label class="check"><input type="checkbox" id="showPasswords"> Show passwords</label>
                <button class="outline">Update password</button></form>
            <?php endif ?>
        </section>
    </div>
    <?php
}
