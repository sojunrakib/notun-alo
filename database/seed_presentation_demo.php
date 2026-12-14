<?php
/** Add presentation fixtures without replacing existing users, tasks, or stock. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
session_save_path(__DIR__ . '/../tests');
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cancellations.php';

$root = dirname(__DIR__);
$seedVersion = 'presentation-demo-v1';
$pdo->exec("CREATE TABLE IF NOT EXISTS demo_seed_records (
    seed_version VARCHAR(80) NOT NULL,record_type VARCHAR(30) NOT NULL,record_key VARCHAR(100) NOT NULL,
    record_id BIGINT NOT NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(seed_version,record_type,record_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Reuse real saved detection results and their matching original/annotated photos.
$sources=[];
$photoBase=realpath($root.'/uploads/plastic_reviews');
foreach ($pdo->query("SELECT * FROM plastic_detection_reviews WHERE transparent_count+colored_count>0 ORDER BY id DESC")->fetchAll() as $candidate) {
    if (str_contains($candidate['photo_path'],'presentation_demo_')) continue;
    $original=realpath($root.'/'.$candidate['photo_path']);
    $preview=realpath($root.'/'.$candidate['preview_path']);
    if (!$photoBase || !$original || !$preview || !str_starts_with($original,$photoBase.DIRECTORY_SEPARATOR) || !str_starts_with($preview,$photoBase.DIRECTORY_SEPARATOR)) continue;
    $index=count($sources)+1;
    $candidate['photo_path']='uploads/plastic_reviews/presentation_demo_'.$index.'_original.jpg';
    $candidate['preview_path']='uploads/plastic_reviews/presentation_demo_'.$index.'_preview.jpg';
    foreach ([$candidate['photo_path']=>$original,$candidate['preview_path']=>$preview] as $destination=>$source) {
        if (!file_exists($root.'/'.$destination) && !copy($source,$root.'/'.$destination)) throw new RuntimeException('Could not copy demo detection media.');
    }
    $sources[]=$candidate;
    if (count($sources)===2) break;
}
if (!$sources) throw new RuntimeException('At least one saved bottle detection with existing image files is required.');

$products = [
    'notebook'=>['ReLeaf Recycled Paper Notebook','A5 spiral notebook with 100 recycled-paper pages and a textured kraft cover. Demo collection.','Stationery',220,149,'recycled-notebook.png',32],
    'planter'=>['SecondLife Recycled Plastic Planter','A compact sage-green planter made from recovered plastic. Ideal for a desk or balcony. Demo collection; plant shown for styling.','Home Decor',360,249,'recycled-planter.png',20],
    'tote'=>['ReThread Upcycled Cotton Tote','Reusable cream cotton tote with reinforced olive handles, made from reclaimed fabric. Demo collection.','Accessories',280,199,'upcycled-tote.png',10],
    'coasters'=>['ReCircle Recycled Cork Coasters','Set of four textured coasters made from recovered cork and paper. Lightweight and reusable. Demo collection.','Home Decor',160,119,'recycled-coasters.png',40],
    'desk-organizer'=>['ReWood Reclaimed Desk Organizer','Three-compartment desk organizer crafted from reclaimed wood. Keep pens and small stationery together. Demo collection.','Stationery',480,349,'reclaimed-desk-organizer.png',18],
    'glass-vase'=>['ReGlass Recycled Green Vase','Small pale-green vase with a handmade glass texture, made from recovered glass. Demo collection.','Home Decor',420,299,'recycled-glass-vase.png',22],
    'pencil-set'=>['ReWrite Newspaper Pencil Set','Six writing pencils made with rolled recycled newspaper, bundled in natural twine. Demo collection.','Stationery',100,79,'recycled-pencil-set.png',60],
    'wallet'=>['ReDenim Upcycled Card Wallet','Compact denim card wallet made from reclaimed fabric with reinforced stitching. Demo collection.','Accessories',320,229,'upcycled-denim-wallet.png',15],
];
foreach ($products as $product) if (!is_file($root.'/assets/images/demo-products/'.$product[5])) throw new RuntimeException('Missing demo product image: '.$product[5]);

$lock=$pdo->query("SELECT GET_LOCK('notun_alo_presentation_demo_v1',10)")->fetchColumn();
if ((int)$lock!==1) throw new RuntimeException('Another demo seed is running.');
$now=new DateTimeImmutable((string)$pdo->query('SELECT NOW()')->fetchColumn());
$date=static fn(string $relative)=>$now->modify($relative)->format('Y-m-d H:i:s');
$created=0;
try {
    $pdo->beginTransaction();
    // A registry makes reruns additive: completed demo actions and balances are retained.
    $make = function(string $type,string $key,callable $insert) use ($pdo,$seedVersion,&$created): int {
        $tables=['users'=>'users','products'=>'products','pickups'=>'pickups','orders'=>'orders','reviews'=>'plastic_detection_reviews','photos'=>'plastic_detection_review_photos','cancellations'=>'task_cancellations'];
        $find=$pdo->prepare('SELECT record_id FROM demo_seed_records WHERE seed_version=? AND record_type=? AND record_key=?');
        $find->execute([$seedVersion,$type,$key]);
        $id=(int)$find->fetchColumn();
        if ($id) {
            $exists=$pdo->prepare('SELECT id FROM '.$tables[$type].' WHERE id=?'); $exists->execute([$id]);
            if ($exists->fetchColumn()) return $id;
            throw new RuntimeException('A registered demo record was deleted; reconcile it before reseeding: '.$key);
        }
        $id=$insert();
        $pdo->prepare('INSERT INTO demo_seed_records (seed_version,record_type,record_key,record_id) VALUES (?,?,?,?)')->execute([$seedVersion,$type,$key,$id]);
        $created++;
        return $id;
    };
    $demoUsers=[];
    $accounts=[
        'agent'=>['Demo Collection Agent','presentation.agent@notunalo.test','agency','Mirpur, Dhaka','-18 months','-1 day'],
        'samira'=>['Demo Samira Rahman','presentation.samira@notunalo.test','user','House 24, Road 7, Dhanmondi, Dhaka','-18 months','-1 day'],
        'rafi'=>['Demo Rafi Ahmed','presentation.rafi@notunalo.test','user','House 12, Block C, Mirpur 10, Dhaka','-18 months','-2 days'],
        'nadia'=>['Demo Nadia Islam','presentation.nadia@notunalo.test','user','House 18, Road 3, Uttara, Dhaka','-18 months','-3 days'],
        'imran'=>['Demo Imran Hasan','presentation.imran@notunalo.test','user','House 9, Block B, Mohammadpur, Dhaka','-18 months','-2 days'],
        'orange'=>['Demo Reconnect Customer','presentation.reconnect@notunalo.test','user','Demo address, Dhaka','-20 months','-8 months'],
        'red'=>['Demo Inactive Customer','presentation.inactive@notunalo.test','user','Demo address, Dhaka','-24 months','-15 months'],
    ];
    $hash=password_hash('DemoAlo2026!',PASSWORD_DEFAULT);
    foreach ($accounts as $key=>$account) {
        $demoUsers[$key]=$make('users',$key,function() use ($pdo,$account,$hash,$date) {
            $check=$pdo->prepare('SELECT id FROM users WHERE email=?'); $check->execute([$account[1]]);
            if ($check->fetchColumn()) throw new RuntimeException('Reserved demo email already exists outside this seed: '.$account[1]);
            $pdo->prepare('INSERT INTO users (name,email,password,address,phone,role,created_at,last_login_at,last_activity_at) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$account[0],$account[1],$hash,$account[3],'',$account[2],$date($account[4]),$date($account[5]),$date($account[5])]);
            $id=(int)$pdo->lastInsertId();
            if ($account[2]==='user') $pdo->prepare('INSERT INTO rewards (user_id,total_points,lifetime_points) VALUES (?,1200,0)')->execute([$id]);
            return $id;
        });
    }
    $agencyId=$demoUsers['agent'];
    $productIds=[];
    foreach ($products as $key=>$product) $productIds[$key]=$make('products',$key,function() use ($pdo,$product) {
        $pdo->prepare('INSERT INTO products (name,description,category,price_points,price_cash,image_url,stock) VALUES (?,?,?,?,?,?,?)')
            ->execute([$product[0],$product[1],$product[2],$product[3],$product[4],'assets/images/demo-products/'.$product[5],$product[6]]);
        return (int)$pdo->lastInsertId();
    });

    $saveCancellation=function(string $key,int $pickupId,?int $orderId,int $userId,string $type,string $reason,string $details,?int $refund,string $when) use ($make,$pdo,$agencyId) {
        $make('cancellations',$key,function() use ($pdo,$pickupId,$orderId,$userId,$type,$reason,$details,$refund,$when,$agencyId) {
            $pdo->prepare('INSERT INTO task_cancellations (pickup_id,order_id,user_id,agency_id,task_type,reason_code,reason_label,reason_details,points_refunded,refund_status,cancelled_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$pickupId,$orderId,$userId,$agencyId,$type,$reason,cancellationReasons()[$reason],$details,$refund,$refund===null?'not_applicable':'refunded',$when]);
            return (int)$pdo->lastInsertId();
        });
    };
    $saveReview=function(string $key,int $pickupId,int $userId,array $photos,string $status,string $when) use ($make,$pdo,$agencyId) {
        $reviewId=$make('reviews',$key,function() use ($pdo,$pickupId,$userId,$photos,$status,$when,$agencyId) {
            $clear=array_sum(array_column($photos,'transparent_count')); $colored=array_sum(array_column($photos,'colored_count'));
            $detections=[]; foreach ($photos as $photo) $detections=array_merge($detections,json_decode($photo['detections_json'],true,512,JSON_THROW_ON_ERROR));
            $pdo->prepare('INSERT INTO plastic_detection_reviews (pickup_id,user_id,agency_id,photo_path,preview_path,detections_json,transparent_count,colored_count,points_awarded,status,created_at,confirmed_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$pickupId,$userId,$agencyId,$photos[0]['photo_path'],$photos[0]['preview_path'],json_encode($detections,JSON_THROW_ON_ERROR),$clear,$colored,$status==='confirmed'?$clear*5+$colored*3:0,$status,$when,$status==='confirmed'?$when:null]);
            return (int)$pdo->lastInsertId();
        });
        foreach ($photos as $index=>$photo) $make('photos',$key.'-'.$index,function() use ($pdo,$reviewId,$photo,$when) {
            $pdo->prepare('INSERT INTO plastic_detection_review_photos (review_id,photo_path,preview_path,detections_json,transparent_count,colored_count,created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$reviewId,$photo['photo_path'],$photo['preview_path'],$photo['detections_json'],$photo['transparent_count'],$photo['colored_count'],$when]);
            return (int)$pdo->lastInsertId();
        });
    };
    $pickupSpecs=[
        ['plastic-review-single','samira','Plastic','PET (#1 bottles)',2.5,'assigned',[$sources[0]]],
        ['plastic-review-multiple','rafi','Plastic','Mixed plastic',3.8,'assigned',$sources],
        ['plastic-upload','nadia','Plastic','HDPE (#2 bottles)',4,'assigned',[]],
        ['paper-office','imran','Paper','Office paper (HGP)',5.5,'assigned',[]],
        ['paper-cardboard','samira','Paper','Cardboard / OCC',8,'assigned',[]],
        ['paper-newspaper','rafi','Paper','Newspaper',3,'assigned',[]],
        ['metal-cans','nadia','Metal','Aluminium cans',2.2,'assigned',[]],
        ['metal-steel','imran','Metal','Steel / Iron',6,'assigned',[]],
        ['pending-paper','samira','Paper','Mixed paper',3.2,'pending',[]],
        ['pending-metal','rafi','Metal','Copper wire',1.5,'pending',[]],
        ['completed-plastic','samira','Plastic','PET (#1 bottles)',2.4,'completed',[$sources[0]]],
        ['completed-paper','rafi','Paper','Office paper (HGP)',6,'completed',[]],
        ['completed-metal','imran','Metal','Aluminium cans',3.5,'completed',[]],
        ['cancelled-paper','nadia','Paper','Mixed paper',4,'cancelled',[]],
        ['cancelled-metal','imran','Metal','Mixed metal',5,'cancelled',[]],
        ['cancelled-unreachable','samira','Paper','Cardboard / OCC',6,'cancelled',[],'unreachable','Demo: road access was blocked, so the agent could not reach the pickup.'],
        ['cancelled-no-contact','rafi','Plastic','PET (#1 bottles)',2,'cancelled',[],'customer_unavailable','Demo: the customer was unavailable at the scheduled time.'],
        ['cancelled-not-accepted','nadia','Metal','Mixed metal',4,'cancelled',[],'unsupported_items','Demo: the items included materials our collection service does not accept.'],
        ['cancelled-description','imran','Paper','Mixed paper',3,'cancelled',[],'description_mismatch','Demo: the material was contaminated and did not match the request description.'],
        ['cancelled-customer-declined','samira','Plastic','Mixed plastic',2.5,'cancelled',[],'customer_declined','Demo: the customer no longer needed a collection.'],
        ['cancelled-unsafe','rafi','Metal','Steel / Iron',7,'cancelled',[],'unsafe_location','Demo: unsafe access to the collection point prevented pickup.'],
        ['cancelled-other','nadia','Paper','Newspaper',2.2,'cancelled',[],'other','Demo: duplicate request submitted for the same collection.'],
    ];
    foreach ($pickupSpecs as $index=>$spec) {
        [$key,$customer,$category,$subcategory,$weight,$status,$photos]=$spec;
        $userId=$demoUsers[$customer];
        $when=$date($status==='cancelled'?'-'.(3+$index%12).' days':($status==='completed'?'-3 days':'-'.(60+$index).' minutes'));
        $completed=$status==='completed'?$date('-2 days'):null;
        $pickupId=$make('pickups',$key,function() use ($pdo,$userId,$category,$subcategory,$weight,$status,$when,$completed,$date,$agencyId,$photos) {
            $pdo->prepare("INSERT INTO pickups (user_id,agency_id,category,subcategory,estimated_weight,status,schedule_date,task_type,created_at,completed_at) VALUES (?,?,?,?,?,?,?,'pickup',?,?)")
                ->execute([$userId,$status==='pending'?null:$agencyId,$category,$subcategory,$weight,$status,substr($status==='completed'?$completed:($status==='cancelled'?$when:$date('+1 day')),0,10),$when,$completed]);
            $id=(int)$pdo->lastInsertId();
            if ($status==='completed') {
                $points=$category==='Plastic'?array_sum(array_column($photos,'transparent_count'))*5+array_sum(array_column($photos,'colored_count'))*3:(int)round($weight*($category==='Paper'?15:30));
                $pdo->prepare('UPDATE rewards SET total_points=total_points+?,lifetime_points=lifetime_points+? WHERE user_id=?')->execute([$points,$points,$userId]);
            }
            return $id;
        });
        if ($photos) $saveReview($key,$pickupId,$userId,$photos,$status==='completed'?'confirmed':'pending',$completed ?? $when);
        if ($status==='cancelled') $saveCancellation($key,$pickupId,null,$userId,'pickup',$spec[7] ?? ($category==='Paper'?'unsupported_items':'description_mismatch'),
            $spec[8] ?? ($category==='Paper'?'Demo: the items were mixed household waste, not recyclable paper.':'Demo: the items did not match the metal pickup description.'),null,(new DateTimeImmutable($when))->modify('+1 day')->format('Y-m-d H:i:s'));
    }
    $orderSpecs=[
        ['assigned-notebook','samira','notebook','points','assigned'],
        ['assigned-planter','nadia','planter','cash','assigned'],
        ['delivered-tote','rafi','tote','points','delivered'],
        ['delivered-notebook','imran','notebook','cash','delivered'],
        ['confirmed-planter','samira','planter','points','confirmed'],
        ['pending-tote','rafi','tote','cash','pending'],
        ['cancelled-notebook','nadia','notebook','points','cancelled'],
        ['cancelled-coasters','samira','coasters','points','cancelled','customer_unavailable','Demo: the customer could not receive the parcel; points and stock were returned.'],
        ['cancelled-organizer','rafi','desk-organizer','cash','cancelled','unreachable','Demo: the delivery location was inaccessible and no payment was collected.'],
        ['cancelled-vase','nadia','glass-vase','points','cancelled','customer_declined','Demo: the customer changed their mind before delivery; points and stock were returned.'],
        ['cancelled-pencils','imran','pencil-set','cash','cancelled','description_mismatch','Demo: the parcel did not match the requested product; no cash was collected.'],
        ['cancelled-wallet','samira','wallet','points','cancelled','other','Demo: a duplicate order was identified before delivery; points and stock were returned.'],
    ];
    foreach ($orderSpecs as $orderSpec) {
        [$key,$customer,$productKey,$payment,$status]=$orderSpec;
        $userId=$demoUsers[$customer]; $product=$products[$productKey]; $productId=$productIds[$productKey];
        $paid=$payment==='points'?$product[3]:null;
        $when=$date(in_array($status,['delivered','cancelled'],true)?'-5 days':'-1 day');
        $delivered=$status==='delivered'?$date('-3 days'):null;
        $orderId=$make('orders',$key,function() use ($pdo,$userId,$productId,$payment,$status,$paid,$when,$delivered,$agencyId) {
            $pdo->prepare('INSERT INTO orders (user_id,agency_id,product_id,payment_type,status,created_at,points_paid,delivered_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$userId,in_array($status,['assigned','delivered','cancelled'],true)?$agencyId:null,$productId,$payment,$status,$when,$paid,$delivered]);
            $id=(int)$pdo->lastInsertId();
            if ($status!=='cancelled') {
                $pdo->prepare('UPDATE products SET stock=stock-1 WHERE id=?')->execute([$productId]);
                if ($paid!==null) $pdo->prepare('UPDATE rewards SET total_points=total_points-? WHERE user_id=?')->execute([$paid,$userId]);
            }
            return $id;
        });
        if (!in_array($status,['assigned','delivered','cancelled'],true)) continue;
        $pickupId=$make('pickups','delivery-'.$key,function() use ($pdo,$userId,$agencyId,$product,$status,$orderId,$when,$delivered,$date) {
            $taskStatus=match($status){'delivered'=>'completed','cancelled'=>'cancelled',default=>'assigned'};
            $pdo->prepare("INSERT INTO pickups (user_id,agency_id,category,estimated_weight,status,schedule_date,task_type,order_id,created_at,completed_at) VALUES (?,?,?,0,?,?,'delivery',?,?,?)")
                ->execute([$userId,$agencyId,$product[0],$taskStatus,substr($delivered ?? ($status==='cancelled'?$when:$date('+1 day')),0,10),$orderId,$when,$delivered]);
            return (int)$pdo->lastInsertId();
        });
        if ($status==='cancelled') $saveCancellation($key,$pickupId,$orderId,$userId,'delivery',$orderSpec[5] ?? 'customer_declined',$orderSpec[6] ?? 'Demo: the customer no longer needed the item. Reserved stock and the original points charge were returned.',$paid,$date('-4 days'));
    }
    refreshChurnScores($pdo);
    $pdo->commit();
    echo "Presentation demo ready; $created new registry records. Existing demo actions are preserved on reruns.\n";
    echo 'Demo agent: presentation.agent@notunalo.test (ID '.$agencyId.")\n";
    echo 'Demo customer: presentation.samira@notunalo.test' . "\n";
    echo 'Demo account password: DemoAlo2026!' . "\n";
    session_destroy();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
} finally {
    $pdo->query("SELECT RELEASE_LOCK('notun_alo_presentation_demo_v1')");
}
