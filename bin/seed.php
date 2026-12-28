<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit();
}
function seed(array $ids): void
{
    $list = [
        [
            'Omega Seamaster',
            'Watches',
            'omega',
            32000,
            500,
            0,
            18858,
            5,
            'Grey dial, brushed steel bracelet and an orange dive scale. Light surface marks on the clasp. Includes the travel case.',
        ],
        [
            'Fujifilm X Series',
            'Cameras',
            'fuji',
            15500,
            500,
            0,
            4525,
            4,
            'Compact silver camera with a fixed lens and optical finder. Includes the lens cap, strap and one battery.',
        ],
        [
            'Studio Wireless 03',
            'Audio',
            'phones',
            4500,
            250,
            0,
            7522,
            3,
            'Over-ear wireless headphones in satin black. Fresh ear cushions, soft case and charging cable included.',
        ],
        [
            'Crimson Flyknit',
            'Sneakers',
            'runner',
            6200,
            200,
            0,
            12064,
            5,
            'Red knit running shoes in UK size 8. Tried on indoors. Original box included.',
        ],
        [
            'Angle Desk Lamp',
            'Design',
            'lamp',
            2200,
            100,
            0,
            17908,
            2,
            'Adjustable matte black reading lamp with a weighted base and brass-tone fittings. Bulb included.',
        ],
        [
            'Polaroid Instant',
            'Cameras',
            'instant',
            5900,
            100,
            500,
            29100,
            0,
            'Classic instant camera with a folding viewfinder and flash. Film sold separately. A refundable deposit is required.',
        ],
        [
            'Ivory Lounge Chair',
            'Design',
            'chair',
            8000,
            500,
            0,
            43820,
            2,
            'Button-tufted chair with linen upholstery and pale timber legs. Local collection in Kolkata.',
        ],
        [
            'Cognac Suede Low',
            'Sneakers',
            'cognac',
            3400,
            100,
            0,
            48320,
            3,
            'Low-profile suede sneakers in warm brown. UK size 9, with spare laces and the original box.',
        ],
        [
            'Minimalist 38',
            'Watches',
            'dial',
            7800,
            200,
            0,
            60319,
            5,
            'White dial, rose-tone markers and a stitched brown leather strap. A spare strap is included.',
        ],
        [
            'Dreadnought Acoustic',
            'Audio',
            'guitar',
            10600,
            200,
            0,
            87360,
            2,
            'Steel-string acoustic with a spruce top and warm body tone. Includes padded gig bag.',
        ],
    ];
    $members = [$ids['ravi'], $ids['neha'], $ids['joel']];
    foreach ($list as $i => [$title, $category, $photo, $open, $step, $deposit, $seconds, $count, $details]) {
        $id = createLot($ids['seller'], [
            'title' => $title,
            'category' => $category,
            'photo' => $photo,
            'opening' => $open * 100,
            'increment_by' => $step * 100,
            'deposit' => $deposit * 100,
            'duration' => $seconds,
            'details' => $details,
            'item_condition' => $i % 2 ? 'Excellent' : 'Like new',
        ]);
        moderate($id, 'live');
        if ($i === 0) {
            query('UPDATE lots SET featured=1 WHERE id=?', [$id]);
        }
        for ($j = 0; $j < $count; $j++) {
            submitBid($id, $members[$j % 3], ($open + $j * $step) * 100, false);
            // Spread the sample history over the preceding minutes.
            $stamp = time() - ($count - $j) * 240;
            query('UPDATE bids SET created=? WHERE lot_id=? ORDER BY id DESC LIMIT 1', [$stamp, $id]);
            query('UPDATE offers SET created=? WHERE lot_id=? ORDER BY id DESC LIMIT 1', [$stamp, $id]);
        }
    }
}
