<?php
// Render the actual agency controller with temporary fixtures, never live tasks.
if (PHP_SAPI !== 'cli') exit(1);
chdir(__DIR__ . '/..');
session_save_path(__DIR__);
require_once 'includes/config.php';
foreach (['users','pickups','orders','plastic_detection_reviews','plastic_detection_review_photos'] as $table) {
    $definition=$pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
    $definition=preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $definition);
    $definition=preg_replace('/^\s*CONSTRAINT[^\n]+\n/m', '', $definition);
    $definition=preg_replace('/,(\r?\n\))/', '$1', $definition);
    $pdo->exec($definition);
}
$pdo->exec("INSERT INTO users (id,name,email,password,address,phone,role) VALUES
    (1,'Demo Agent','agent@example.test','unused','Dhaka','01700000001','agency'),
    (2,'Samira Rahman','customer@example.test','unused','House 24, Road 7, Dhanmondi, Dhaka','01700000002','user')");
$insert=$pdo->prepare("INSERT INTO pickups (id,user_id,agency_id,category,subcategory,estimated_weight,status,schedule_date,task_type,created_at)
    VALUES (?,2,1,?,?,4.5,'assigned',CURDATE(),'pickup','2026-10-01 12:00:00')");
for ($id=1001;$id<=1013;$id++) {
    $category=match($id) {1013,1012=>'Plastic',1011,1009=>'Metal',default=>'Paper'};
    $insert->execute([$id,$category,$category==='Plastic' ? 'PET (#1 bottles)' : 'Mixed '.$category]);
}
$pdo->exec("UPDATE pickups SET task_type='delivery',category='Reusable carry bag',subcategory=NULL,estimated_weight=0,order_id=12 WHERE id=1010;
    INSERT INTO orders (id,user_id,agency_id,product_id,payment_type,status) SELECT 12,2,1,id,'cash','assigned' FROM products ORDER BY id LIMIT 1;
    INSERT INTO plastic_detection_reviews (id,pickup_id,user_id,agency_id,photo_path,preview_path,detections_json,transparent_count,colored_count,status)
    VALUES (1,1013,2,1,'fixture.jpg','fixture.jpg','[]',8,3,'pending');
    INSERT INTO plastic_detection_review_photos (id,review_id,photo_path,preview_path,detections_json,transparent_count,colored_count)
    VALUES (1,1,'fixture.jpg','fixture.jpg','[]',5,2),(2,1,'fixture.jpg','fixture.jpg','[]',3,1)");
$_SESSION['user_id']=1; $_SESSION['role']='agency'; $_SESSION['name']='Demo Agent'; $_SESSION['lang']='en';
$_SERVER['REQUEST_METHOD']='GET';
$seen=[];
$previewDirectory=__DIR__ . '/../scratch/agency-preview';
if (in_array('--preview',$argv,true) && !is_dir($previewDirectory)) mkdir($previewDirectory,0755,true);
foreach ([1=>6,2=>6,3=>1,999=>1,0=>6] as $requestedPage=>$expectedCount) {
    $_GET['page']=$requestedPage;
    ob_start(); require 'agency.php'; $html=ob_get_clean();
    preg_match_all('/<article class="agent-task" aria-labelledby="task-title-(\d+)"/',$html,$matches);
    if (count($matches[1])!==$expectedCount) throw new RuntimeException('Incorrect page size for page '.$requestedPage);
    if ($requestedPage>=1 && $requestedPage<=3) {
        $seen=array_merge($seen,$matches[1]);
        if (in_array('--preview',$argv,true)) file_put_contents($previewDirectory.'/page-'.$requestedPage.'.html',$html);
    }
    if ($requestedPage===1 && (!str_contains($html,'plastic-review__gallery') || !str_contains($html,'plastic-upload-form') || !str_contains($html,'Mark as delivered'))) {
        throw new RuntimeException('Missing pickup, upload, review, or delivery controls.');
    }
}
if (count($seen)!==13 || count(array_unique($seen))!==13) throw new RuntimeException('A task was skipped or duplicated across pages.');
$pdo->exec("UPDATE pickups SET status='completed'");
$_GET['page']=3;
ob_start(); require 'agency.php'; $empty=ob_get_clean();
if (str_contains($empty,'<article class="agent-task"') || !str_contains($empty,'All caught up')) throw new RuntimeException('Empty assigned list is incorrect.');
session_destroy();
echo "PASS: six-task pages, all 13 tasks reachable once, invalid-page clamping, mixed task controls, and empty state.\n";
