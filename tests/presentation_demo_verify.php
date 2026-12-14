<?php
// Read-only integrity checks for the initial presentation dataset.
if (PHP_SAPI !== 'cli') exit(1);
session_save_path(__DIR__);
require_once __DIR__ . '/../includes/config.php';
$seed='presentation-demo-v1';
$checks=0;
function verifyDemo(bool $condition,string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
$records=$pdo->prepare('SELECT * FROM demo_seed_records WHERE seed_version=?');$records->execute([$seed]);$records=$records->fetchAll();
$tables=['users'=>'users','products'=>'products','pickups'=>'pickups','orders'=>'orders','reviews'=>'plastic_detection_reviews','photos'=>'plastic_detection_review_photos','cancellations'=>'task_cancellations'];
$ids=[];
foreach ($records as $record) {
    $type=$record['record_type'];
    $find=$pdo->prepare('SELECT * FROM '.$tables[$type].' WHERE id=?'); $find->execute([$record['record_id']]);
    $row=$find->fetch(); verifyDemo((bool)$row,'Missing registered demo row');
    $ids[$type][$record['record_key']]=$row;
}
verifyDemo(count($ids['products'])===8,'Eight demo products expected');
verifyDemo(count($ids['pickups'])===32,'Thirty-two demo pickup/delivery tasks expected');
verifyDemo(count($ids['orders'])===12,'Twelve demo orders expected');
$root=dirname(__DIR__);
foreach ($ids['products'] as $product) {
    verifyDemo(is_file($root.'/'.$product['image_url']),'Product image missing');
    verifyDemo((int)$product['stock']>=0,'Negative inventory');
}
$assigned=array_filter($ids['pickups'],static fn($p)=>$p['status']==='assigned');
verifyDemo(count($assigned)===10,'Demo agent should initially have ten assigned tasks');
foreach ($ids['reviews'] as $review) {
    $pickup=$pdo->prepare('SELECT * FROM pickups WHERE id=?');$pickup->execute([$review['pickup_id']]);$pickup=$pickup->fetch();
    verifyDemo(strtolower($pickup['category'])==='plastic' && $pickup['task_type']!=='delivery','Detection attached to a nonplastic task');
    $photos=$pdo->prepare('SELECT * FROM plastic_detection_review_photos WHERE review_id=?');$photos->execute([$review['id']]);$photos=$photos->fetchAll();
    verifyDemo((int)$review['transparent_count']===array_sum(array_column($photos,'transparent_count')) && (int)$review['colored_count']===array_sum(array_column($photos,'colored_count')),'Review counts do not match photo totals');
    foreach ($photos as $photo) verifyDemo(is_file($root.'/'.$photo['photo_path']) && is_file($root.'/'.$photo['preview_path']),'Plastic original or preview missing');
    if ($review['status']==='confirmed') verifyDemo($pickup['status']==='completed' && $pickup['completed_at']!==null && (int)$review['points_awarded']===(int)$review['transparent_count']*5+(int)$review['colored_count']*3,'Confirmed review inconsistent');
}
foreach ($ids['orders'] as $order) {
    $tasks=$pdo->prepare('SELECT * FROM pickups WHERE order_id=?');$tasks->execute([$order['id']]);$tasks=$tasks->fetchAll();
    if (in_array($order['status'],['assigned','delivered','cancelled'],true)) {
        verifyDemo(count($tasks)===1,'Order must have exactly one delivery task');
        verifyDemo($tasks[0]['status']===match($order['status']){'delivered'=>'completed','cancelled'=>'cancelled',default=>'assigned'},'Delivery/order statuses disagree');
        if ($order['status']==='delivered') verifyDemo($order['delivered_at']!==null && $tasks[0]['completed_at']===$order['delivered_at'],'Delivery timestamps are inconsistent');
    } else verifyDemo(count($tasks)===0,'Unassigned order has a delivery task');
}
foreach ($ids['cancellations'] as $cancellation) {
    verifyDemo($cancellation['reason_code']!=='' && $cancellation['reason_details']!=='' && $cancellation['cancelled_at']!==null,'Cancellation reason missing');
    if ($cancellation['order_id']!==null) {
        $order=$pdo->prepare('SELECT payment_type,points_paid FROM orders WHERE id=?');$order->execute([$cancellation['order_id']]);$order=$order->fetch();
        verifyDemo($order['payment_type']==='points'
            ? $cancellation['refund_status']==='refunded' && (int)$cancellation['points_refunded']===(int)$order['points_paid']
            : $cancellation['refund_status']==='not_applicable' && $cancellation['points_refunded']===null,'Demo refund inconsistent');
    }
}
verifyDemo(count($ids['cancellations'])===15,'Fifteen demo cancellations expected');
foreach (['orange'=>'medium','red'=>'high','samira'=>'low'] as $key=>$expected) {
    $score=$pdo->prepare('SELECT risk_label FROM user_ml_scores WHERE user_id=?');$score->execute([$ids['users'][$key]['id']]);
    verifyDemo($score->fetchColumn()===$expected,'Demo churn group incorrect');
}
foreach ($ids['products'] as $key=>$product) {
    verifyDemo((int)$product['stock']===['notebook'=>30,'planter'=>18,'tote'=>8,'coasters'=>40,'desk-organizer'=>18,'glass-vase'=>22,'pencil-set'=>60,'wallet'=>15][$key],'Initial demo stock does not reconcile');
}
foreach (['samira','rafi','nadia','imran'] as $customer) {
    $userId=(int)$ids['users'][$customer]['id']; $earned=0; $spent=0;
    foreach ($ids['pickups'] as $pickup) {
        if ((int)$pickup['user_id']!==$userId || $pickup['status']!=='completed' || $pickup['task_type']==='delivery') continue;
        if ($pickup['category']==='Plastic') {
            foreach ($ids['reviews'] as $review) if ((int)$review['pickup_id']===(int)$pickup['id']) $earned+=(int)$review['points_awarded'];
        } else $earned+=(int)round((float)$pickup['estimated_weight']*($pickup['category']==='Paper'?15:30));
    }
    foreach ($ids['orders'] as $order) if ((int)$order['user_id']===$userId && $order['status']!=='cancelled') $spent+=(int)$order['points_paid'];
    $reward=$pdo->prepare('SELECT total_points,lifetime_points FROM rewards WHERE user_id=?'); $reward->execute([$userId]); $reward=$reward->fetch();
    verifyDemo((int)$reward['total_points']===1200+$earned-$spent,'Demo available points do not reconcile');
    verifyDemo((int)$reward['lifetime_points']===$earned,'Demo lifetime recycling points do not reconcile');
}
// Exercise the real portal with the newly inserted agent, without submitting actions.
chdir($root);
$_SESSION['user_id']=(int)$ids['users']['agent']['id'];
$_SESSION['role']='agency'; $_SESSION['name']='Demo Collection Agent'; $_SESSION['lang']='en';
$_SERVER['REQUEST_METHOD']='GET';
foreach ([1=>6,2=>4] as $page=>$count) {
    $_GET['page']=$page;
    ob_start(); require 'agency.php'; $html=ob_get_clean();
    verifyDemo(substr_count($html,'<article class="agent-task"')===$count,'Demo agent page size incorrect');
    if ($page===1) {
        verifyDemo(substr_count($html,'<div class="plastic-review__gallery"')===2,'Saved reviews missing on first page');
        verifyDemo(str_contains($html,'plastic-upload-form'),'Fresh plastic upload example missing');
    }
}
session_destroy();
echo "PASS: $checks demo data/media checks. 8 products, 32 tasks, 12 orders, 3 saved reviews, 15 cancellation records.\n";
