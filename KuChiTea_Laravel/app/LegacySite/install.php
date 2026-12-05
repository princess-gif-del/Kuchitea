<?php
/*
 * One-time installer:
 * Creates the database, tables, and demo data.
 *
 * Open: http://localhost/kuchitea/install.php
 * IMPORTANT: DELETE THIS FILE AFTER INSTALLATION.
 */

require_once __DIR__ . '/config.php';

date_default_timezone_set(TIMEZONE);
set_time_limit(300);

header('Content-Type: text/html; charset=utf-8');

echo '<!doctype html>
<meta charset="utf-8">
<body style="font-family:system-ui;background:#241510;color:#f2e8dc;max-width:640px;margin:40px auto;line-height:1.6">';


/* ==========================================
   DATABASE CONNECTION
========================================== */

try {

    $root = new PDO(
        'mysql:host=' . DB_HOST . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        ]
    );

    $root->exec(
        'CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '`
         CHARACTER SET utf8mb4
         COLLATE utf8mb4_unicode_ci'
    );

    $db = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

    $db->exec("SET time_zone = '+08:00'");

} catch (Throwable $e) {

    exit(
        '<h2>Cannot connect to MySQL</h2>
        <p>Start MySQL in the XAMPP Control Panel, then check DB_* in config.php.</p>
        <pre>' . htmlspecialchars($e->getMessage()) . '</pre>'
    );
}


/* ==========================================
   CHECK EXISTING INSTALLATION
========================================== */

$installed = false;

try {
    $installed = (int) $db->query(
        'SELECT COUNT(*) FROM users'
    )->fetchColumn() > 0;

} catch (Throwable $e) {
    // Database tables may not exist yet.
}

if ($installed && !isset($_GET['reset']) && !in_array('--reset', $argv ?? [], true)) {

    exit(
        '<h2>Already installed</h2>
        <p>The database already has data.
        To wipe everything and start over, open
        <a style="color:#d9a05b" href="?reset=1">install.php?reset=1</a>.</p>'
    );
}


/* ==========================================
   1. DATABASE SCHEMA
========================================== */

$sql = preg_replace(
    '/^--.*$/m',
    '',
    file_get_contents(__DIR__ . '/database/schema.sql')
);

foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
    $db->exec($stmt);
}


/* ==========================================
   2. BRANCHES
========================================== */

// Coordinates are approximate.
// Edit branch information later in Admin > Branches.

$branches = [
    // name, address, phone, hours, lat, lng

    [
        'Ku Chí Tea – Bauan',
        'Beside PNB, San Jose St., Barangay Poblacion, 2nd District, Bauan, Batangas',
        null,
        '9:00 AM – 8:00 PM',
        13.7917,
        121.0097
    ],

    [
        'Ku Chí Tea – Candelaria',
        'Candeland Center, Del Valle St., Candelaria, Quezon',
        null,
        '9:00 AM – 8:30 PM',
        13.9291,
        121.4245
    ],

    [
        'Ku Chí Tea – Rosario',
        'V. Escano St., Barangay C, 4th District, Rosario, Batangas',
        null,
        '9:00 AM – 9:30 PM',
        13.8442,
        121.2063
    ],

    [
        'Ku Chí Tea – Lipa City',
        'President Jose P. Laurel Highway, Barangay Pilahan, Sabang, 6th District, Lipa City, Batangas',
        null,
        '11:00 AM – 9:45 PM',
        13.9411,
        121.1631
    ],

    [
        'Ku Chí Tea – Alangilan',
        'National Road, Barangay Alangilan, Batangas City',
        null,
        '9:00 AM – 9:30 PM',
        13.7878,
        121.0765
    ],

    [
        'Ku Chí Tea – San Juan',
        '009 De Villa St., Barangay Poblacion, 4th District, San Juan, Batangas',
        null,
        '9:00 AM – 9:30 PM',
        13.8277,
        121.3997
    ],
];

$ib = $db->prepare(
    'INSERT INTO branches(name,address,phone,hours,lat,lng)
     VALUES(?,?,?,?,?,?)'
);

foreach ($branches as $b) {
    $ib->execute([
        $b[0],
        $b[1],
        $b[2],
        $b[3],
        $b[4],
        $b[5]
    ]);
}


/* ==========================================
   3. CATEGORIES AND PRODUCTS
========================================== */

$cats = [
    ['Kuchi Premier', 1],
    ['Coffee Over Ice', 1],
    ['Frappe', 1],
    ['Hot Drinks', 1],
    ['Taiwan\'s Klasiks', 1],
    ['Rice Bowl', 0],
    ['Snacks', 0]
];

$ic = $db->prepare(
    'INSERT INTO categories(name,is_drink,sort)
     VALUES(?,?,?)'
);

foreach ($cats as $i => $c) {
    $ic->execute([
        $c[0],
        $c[1],
        $i
    ]);
}


/*
 * Real Ku Chí Tea menu.
 * Five items per category.
 *
 * Drinks: Medium price
 * Hot drinks: 12 oz price
 * Rice bowls: Single-rice price
 * Snacks: Solo price
 */

$products = [

    // Kuchi Premier
    [1, 'Kuchi Brown Sugar', 99, '#5b3a29', 0, 'Our signature brown sugar milk tea with tiger-stripe syrup.'],

    [1, 'Oreo Matcha Creme', 115, '#8fa55b', 1, 'A creamy matcha drink blended with the rich taste of Oreo cookies, creating a delicious combination of earthy matcha and sweet chocolatey goodness.', 'oreo-matcha-creme.png'],

    [1, 'Cookie Rebel Creme', 99, '#6e4a34', 0, 'Cookies and cream with a rich creme topping.'],

    [1, 'Dark Choco Creme', 99, '#3a3430', 0, 'Deep dark chocolate topped with creme.'],

    [1, 'Nutella Creme Cake', 134, '#8a5a3b', 0, 'Nutella-flavored drink with a creme cake topping.'],


    // Coffee Over Ice
    [2, 'Iced Americano', 105, '#3a3430', 0, 'Espresso over ice, bold and clean.'],

    [2, 'Muscovado Seasalt Latte', 125, '#8a5a3b', 0, 'Espresso and milk with muscovado and a hint of sea salt.'],

    [2, 'Caramel Macchiato', 135, '#c9a47e', 0, 'Espresso, milk and caramel drizzle.'],

    [2, 'Spanish Latte', 130, '#b98b5e', 0, 'Sweet and creamy iced latte with condensed milk.'],

    [2, 'Iced Matcha', 125, '#8fa55b', 0, 'Matcha and milk over ice. Non-coffee.'],


    // Frappe
    [3, 'Strawberries & Creme', 129, '#d96b7a', 0, 'Strawberry frappe with whipped cream. Non-coffee.'],

    [3, 'Cookie Hazelnut', 140, '#6e4a34', 0, 'Hazelnut frappe blended with cookies.'],

    [3, 'Matcha Creme', 135, '#7f9457', 0, 'Matcha frappe topped with whipped cream.'],

    [3, 'Belgian Choco', 135, '#4a2f22', 0, 'Rich Belgian chocolate frappe.'],

    [3, 'Caramel Frappe', 145, '#c4975f', 0, 'Coffee frappe with caramel.'],


    // Hot Drinks
    [4, 'Hot Choco', 99, '#5b3a29', 0, 'Warm and creamy chocolate (12 oz).'],

    [4, 'Caramel Cloud Macchiato', 115, '#c9a47e', 0, 'Hot espresso with milk foam and caramel (12 oz).'],

    [4, 'Americano', 85, '#3a3430', 0, 'Hot espresso with water, bold and clean (12 oz).'],

    [4, 'Cappuccino', 99, '#a58cc0', 0, 'Espresso with thick milk foam (12 oz).'],

    [4, 'Matcha Latte', 125, '#8fa55b', 0, 'Hot matcha and steamed milk (12 oz).'],


    // Taiwan's Klasiks
    [5, 'Pearl Milktea', 89, '#8a5a3b', 0, 'The classic: milk tea with chewy pearls.'],

    [5, 'Strawberry', 89, '#d96b7a', 0, 'Fresh strawberry flavor, sweet and refreshing.'],

    [5, 'Okinawa Deluxe', 99, '#6e4a34', 1, 'Roasted brown sugar milk tea, the deluxe way: rich, smooth and not too sweet.'],

    [5, 'Lychee Yogurt', 99, '#e8c9c0', 0, 'Creamy yogurt drink with sweet lychee.'],

    [5, 'Lemon Yakult', 99, '#e0b441', 0, 'Lemon, Yakult and tea. Light and tangy.'],


    // Rice Bowl
    [6, 'Krispy Chicken', 135, '#d9a05b', 0, 'Crispy and golden-fried chicken served over rice, with a satisfying crunch in every bite.'],

    [6, 'Tapsilog', 135, '#c98a4b', 0, 'Beef tapa, garlic rice and egg.'],

    [6, 'Tosilog', 135, '#d08a3c', 0, 'Sweet tocino, garlic rice and egg.'],

    [6, 'Savory Beef', 105, '#8a5a3b', 0, 'Savory beef over rice.'],

    [6, 'Sweet Glaze', 135, '#c98a4b', 0, 'Krispy chicken coated in a sweet glaze, served over rice.'],


    // Snacks
    [7, 'Cheesedilla', 129, '#e3b866', 0, 'Toasted tortilla filled with melted cheese.'],

    [7, 'Chicken Wrap', 125, '#d8b98a', 0, 'Chicken wrapped in a soft tortilla.'],

    [7, 'Shanghai', 79, '#d8b98a', 0, 'Crispy fried Filipino lumpia rolls.'],

    [7, 'Gyoza', 68, '#efe3d0', 0, 'Pan-fried dumplings with a crisp bottom.'],

    [7, 'Nacho Fries', 124, '#e6c27a', 0, 'Fries topped with nacho cheese and toppings.'],
];


/* ==========================================
   PRODUCT SIZES AND PRICES
========================================== */

$sizes = [

    'Kuchi Brown Sugar' => 'M=99,L=109',
    'Oreo Matcha Creme' => 'M=115,L=125',
    'Cookie Rebel Creme' => 'M=99,L=109',
    'Dark Choco Creme' => 'M=99,L=109',
    'Nutella Creme Cake' => 'M=134,L=144',

    'Iced Americano' => 'S=89,M=105,L=110',
    'Muscovado Seasalt Latte' => 'S=99,M=125,L=130',
    'Caramel Macchiato' => 'S=110,M=135,L=150',
    'Spanish Latte' => 'S=110,M=130,L=140',
    'Iced Matcha' => 'S=115,M=125,L=140',

    'Strawberries & Creme' => 'M=129,L=139',
    'Cookie Hazelnut' => 'M=140,L=150',
    'Matcha Creme' => 'M=135,L=145',
    'Belgian Choco' => 'M=135,L=145',
    'Caramel Frappe' => 'M=145,L=155',

    'Pearl Milktea' => 'S=79,M=89,L=99',
    'Strawberry' => 'M=89,L=99',
    'Okinawa Deluxe' => 'S=89,M=99,L=109',
    'Lychee Yogurt' => 'M=99,L=105',
    'Lemon Yakult' => 'M=99,L=105',

    'Krispy Chicken' => 'Single Rice=135,Double Rice=149',
    'Tapsilog' => 'Single Rice=135,Double Rice=149',
    'Tosilog' => 'Single Rice=135,Double Rice=149',
    'Savory Beef' => 'Single Rice=105,Double Rice=119',
    'Sweet Glaze' => 'Single Rice=135,Double Rice=149',

    'Cheesedilla' => 'Solo=129,Barkada Pack=249',
    'Chicken Wrap' => 'Solo=125,Barkada Pack=240',
    'Shanghai' => 'Solo=79,Barkada Pack=289',
    'Gyoza' => 'Solo=68,Barkada Pack=149',
    'Nacho Fries' => 'Solo=124,Barkada Pack=184',
];

$ip = $db->prepare(
    'INSERT INTO products
     (category_id,name,price,sizes,tone,featured,description,image)
     VALUES(?,?,?,?,?,?,?,?)'
);

foreach ($products as $p) {

    $ip->execute([
        $p[0],
        $p[1],
        $p[2],
        $sizes[$p[1]] ?? null,
        $p[3],
        $p[4],
        $p[5],
        $p[6] ?? null
    ]);
}


/* ==========================================
   4. CAROUSEL SLIDES
========================================== */

$db->exec("
    INSERT INTO slides
    (badge,title,subtitle,vision,cta_text,cta_link,visual,tone,sort)
    VALUES

    (
        NULL,
        'Milk tea, learned in Taiwan.',
        'Taiwanese milk tea and snacks from the Kuniko couple, brewed fresh since 2019.',
        NULL,
        'Find your branch',
        '#branches',
        'logo',
        '#3e2a20',
        1
    ),

    (
        'About us',
        'Our Mission & Vision',
        'We aim to serve the best Taiwan milk tea products and authentic snacks for customer satisfaction and meeting the highest quality standards.',
        'Be the leading milk tea brand in the Philippines.',
        '',
        '#branches',
        'cup',
        '#5b3a29',
        2
    ),

    (
        'Promo',
        'Collect stickers, get a free drink.',
        'Ask the cashier for a sticker card. Once it is full, you get one free drink. No account needed.',
        NULL,
        '',
        '#branches',
        'card',
        '#4a3226',
        3
    )
");


/* ==========================================
   5. USER ACCOUNTS
========================================== */

$hash = fn($password) => password_hash(
    $password,
    PASSWORD_DEFAULT
);

$iu = $db->prepare(
    'INSERT INTO users
     (name,email,password_hash,role,branch_id,created_at)
     VALUES(?,?,?,?,?,?)'
);

$adminHash = $hash('Admin@123');
$staffHash = $hash('Staff@123');

// One administrator and one staff account per branch.
$branchSlugs = [
    ['Bauan', 'bauan'],
    ['Candelaria', 'candelaria'],
    ['Rosario', 'rosario'],
    ['Lipa City', 'lipa'],
    ['Alangilan', 'alangilan'],
    ['San Juan', 'sanjuan']
];

// Create branch administrators.
foreach ($branchSlugs as $i => [$bn, $slug]) {

    $iu->execute([
        'Admin – ' . $bn,
        'admin' . $slug . '@kuchitea.cafe',
        $adminHash,
        'admin',
        $i + 1,
        date('Y-m-d H:i:s', strtotime('-70 days'))
    ]);
}

// Create owner account.
$iu->execute([
    'Kuchitea (Owner)',
    'owner@kuchitea.cafe',
    $hash('Owner@123'),
    'owner',
    null,
    date('Y-m-d H:i:s', strtotime('-70 days'))
]);

// Create branch staff accounts.
foreach ($branchSlugs as $i => [$bn, $slug]) {

    $iu->execute([
        'Staff – ' . $bn,
        'staff' . $slug . '@kuchitea.cafe',
        $staffHash,
        'staff',
        $i + 1,
        date('Y-m-d H:i:s', strtotime('-65 days'))
    ]);
}


/* ==========================================
   6. SAMPLE SALES HISTORY
========================================== */

// Generate 10–20 sample orders per branch
// within the last 14 days.

$prods = $db->query(
    'SELECT id,name,price,sizes,category_id FROM products'
)->fetchAll();

// Category ID => is it a drink?
$isDrink = [];

foreach ($cats as $i => $c) {
    $isDrink[$i + 1] = $c[1];
}

// Product selection weights.
$weights = array_map(
    fn($p) => in_array($p['category_id'], [1, 5])
        ? 5
        : (in_array($p['category_id'], [4, 6, 7]) ? 2 : 3),
    $prods
);

// Give popular products higher selection weights.
foreach ($prods as $i => $p) {

    if (
        in_array(
            $p['name'],
            ['Okinawa Deluxe', 'Kuchi Brown Sugar', 'Strawberry']
        )
    ) {
        $weights[$i] += 5;
    }
}

// Random product selector.
$pick = function () use ($prods, $weights) {

    $t = random_int(1, array_sum($weights));

    foreach ($weights as $i => $w) {

        $t -= $w;

        if ($t <= 0) {
            return $prods[$i];
        }
    }

    return $prods[0];
};

// Order distribution by hour.
$hours = [
    10 => 3,
    11 => 5,
    12 => 7,
    13 => 6,
    14 => 8,
    15 => 10,
    16 => 12,
    17 => 11,
    18 => 9,
    19 => 6,
    20 => 4
];

// Random order hour selector.
$hourPick = function () use ($hours) {

    $t = random_int(1, array_sum($hours));

    foreach ($hours as $h => $w) {

        $t -= $w;

        if ($t <= 0) {
            return $h;
        }
    }

    return 15;
};

$sugars = [
    '100% sugar',
    '70% sugar',
    '50% sugar',
    '30% sugar'
];


/* ==========================================
   ORDER AND ORDER ITEM STATEMENTS
========================================== */

$io = $db->prepare(
    'INSERT INTO orders
     (order_no,track_code,branch_id,queue_no,status,subtotal,total,created_at,completed_at)
     VALUES(?,?,?,?,?,?,?,?,?)'
);

$usedCodes = [];

// Generate unique tracking codes.
$trackCode = function () use (&$usedCodes) {

    $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    do {

        $c = '';

        for ($i = 0; $i < 8; $i++) {
            $c .= $abc[random_int(0, 31)];
        }

        $c = substr($c, 0, 4) . '-' . substr($c, 4);

    } while (isset($usedCodes[$c]));

    $usedCodes[$c] = 1;

    return $c;
};

$ii = $db->prepare(
    'INSERT INTO order_items
     (order_id,product_id,name,options,price,qty,is_drink)
     VALUES(?,?,?,?,?,?,?)'
);

$now = time();
$count = 0;


/* ==========================================
   GENERATE SAMPLE ORDERS
========================================== */

$db->beginTransaction();

for ($bid = 1; $bid <= 6; $bid++) {

    // Generate 10–20 orders per branch.
    $n = random_int(10, 20);
    $times = [];

    for ($k = 0; $k < $n; $k++) {

        $day = strtotime(
            '-' . random_int(0, 13) . ' days',
            $now
        );

        $ts = mktime(
            $hourPick(),
            random_int(0, 59),
            random_int(0, 59),
            (int) date('n', $day),
            (int) date('j', $day),
            (int) date('Y', $day)
        );

        // Keep every order in the past.
        if ($ts > $now) {
            $ts -= 86400;
        }

        $times[] = $ts;
    }

    sort($times);

    // Queue number restarts every day.
    $queue = [];

    foreach ($times as $ts) {

        $dk = date('ymd', $ts);

        $queue[$dk] = ($queue[$dk] ?? 0) + 1;

        $items = [];
        $sub = 0;

        // Determine the number of items.
        $r = random_int(1, 100);

        $itemCount = $r <= 65
            ? 1
            : ($r <= 95 ? 2 : 3);

        for ($k = $itemCount; $k > 0; $k--) {

            $p = $pick();

            $qty = random_int(1, 10) > 9 ? 2 : 1;

            // Parse product sizes and prices.
            $zs = array_values(
                array_filter(
                    array_map(
                        function ($z) {

                            $q = explode('=', $z);

                            return [
                                'l' => $q[0],
                                'p' => (float) ($q[1] ?? 0)
                            ];
                        },
                        explode(',', (string) $p['sizes'])
                    ),
                    fn($z) => $z['p'] > 0
                )
            );

            if ($zs) {

                $r2 = random_int(1, 100);

                $zi = count($zs) == 3
                    ? ($r2 <= 25 ? 0 : ($r2 <= 80 ? 1 : 2))
                    : ($r2 <= 70 ? 0 : 1);

                $zl = $zs[$zi]['l'];
                $zp = $zs[$zi]['p'];

            } else {

                $zl = null;
                $zp = (float) $p['price'];
            }

            $items[] = [
                $p,
                $qty,
                $zl,
                $zp
            ];

            $sub += $zp * $qty;
        }

        // Determine order status.
        $age = $now - $ts;

        if ($age < 2400) {

            $status = [
                'pending',
                'accepted',
                'preparing',
                'ready'
            ][random_int(0, 3)];

        } else {

            $status = random_int(1, 100) <= 5
                ? 'cancelled'
                : 'completed';
        }

        // Completed order timestamp.
        $done = $status === 'completed'
            ? date(
                'Y-m-d H:i:s',
                $ts + random_int(300, 900)
            )
            : null;

        // Insert order.
        $io->execute([
            sprintf(
                'KC%s-%d-%03d',
                $dk,
                $bid,
                $queue[$dk]
            ),
            $trackCode(),
            $bid,
            $queue[$dk],
            $status,
            $sub,
            $sub,
            date('Y-m-d H:i:s', $ts),
            $done
        ]);

        $oid = $db->lastInsertId();

        // Insert order items.
        foreach ($items as [$p, $qty, $zl, $zp]) {

            $options = implode(
                ', ',
                array_filter([
                    $zl,
                    $isDrink[$p['category_id']]
                        ? $sugars[array_rand($sugars)]
                        : null
                ])
            ) ?: null;

            $ii->execute([
                $oid,
                $p['id'],
                $p['name'],
                $options,
                $zp,
                $qty,
                $isDrink[$p['category_id']]
            ]);
        }

        $count++;
    }
}

$db->commit();


/* ==========================================
   UPDATE PAYMENT RECORDS
========================================== */

$db->exec("
    UPDATE orders
    SET paid_at = created_at
    WHERE status IN ('accepted','preparing','ready','completed')
");

// Record installation activity.
$db->exec("
    INSERT INTO activity_logs(user_name,role,action,details)
    VALUES(
        'installer',
        'system',
        'install',
        'Database created with demo data'
    )
");


/* ==========================================
   INSTALLATION SUCCESS PAGE
========================================== */

echo "
<h1>Installed ✔</h1>

<p>
    Created the database, 6 sample branches, a menu,
    demo staff, admin and owner accounts (no customer accounts),
    and <b>$count</b> sample orders.
</p>

<table border='0' cellpadding='6' style='background:#33211a'>

    <tr>
        <th align='left'>Portal</th>
        <th align='left'>Email</th>
        <th align='left'>Password</th>
    </tr>

    <tr>
        <td>Admin (one per branch)</td>
        <td>
            adminbauan@kuchitea.cafe,
            admincandelaria@…,
            adminrosario@…,
            adminlipa@…,
            adminalangilan@…,
            adminsanjuan@…
        </td>
        <td>Admin@123</td>
    </tr>

    <tr>
        <td>Owner</td>
        <td>owner@kuchitea.cafe</td>
        <td>Owner@123</td>
    </tr>

    <tr>
        <td>Staff (one per branch)</td>
        <td>
            staffbauan@kuchitea.cafe,
            staffcandelaria@…,
            staffrosario@…,
            stafflipa@…,
            staffalangilan@…,
            staffsanjuan@…
        </td>
        <td>Staff@123</td>
    </tr>

</table>

<p>
    Customers don’t need an account: they order as guests,
    pay at the cashier, take a wireless pager (the pager is
    the tracking), and can ask the cashier for a sticker card
    (a full card = one free drink).
</p>

<p>
    Admin / owner sign in at
    <a style='color:#d9a05b' href='admin/login.php'>
        admin/login.php
    </a>,
    staff at
    <a style='color:#d9a05b' href='staff/login.php'>
        staff/login.php
    </a>.
</p>

<p>
    <b>Delete install.php now</b> and change the demo passwords
    before going live.
</p>

<p>
    <a style='color:#d9a05b' href='index.php'>
        Open the website →
    </a>
</p>";