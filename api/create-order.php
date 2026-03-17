<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$SHOP             = "multistep-form.myshopify.com";
$STOREFRONT_TOKEN = getenv("SHOPIFY_STOREFRONT_TOKEN"); // Storefront API token

$input = json_decode(file_get_contents("php://input"), true);
if (!$input) {
    echo json_encode(["error" => "No data received"]);
    exit;
}

$state = $input["state"];

// ── APNE VARIANT IDs YAHAN DALO ──────────────────────────────────────────────
$VARIANT_IDS = [
    "delivery" => [
        "Digital Download Only ($319)"             => "45074704465954",
        "Mail A Hardcopy ($329)"                   => "45074704498722",
        "Email Digital and Mail A Hardcopy ($339)" => "45074704531490",
    ],
    "cover"    => "45074705023010",
    "emblem"   => "45074705088546",
    "proofing" => "45074705252386",
];
// ─────────────────────────────────────────────────────────────────────────────

$deliveryOption  = $state["Delivery Option"];
$deliveryVariant = $VARIANT_IDS["delivery"][$deliveryOption] ?? null;

if (!$deliveryVariant) {
    echo json_encode(["error" => "Invalid delivery option"]);
    exit;
}

// Base line item — diploma details as attributes
$lineItems = [
    [
        "merchandiseId"  => "gid://shopify/ProductVariant/" . $deliveryVariant,
        "quantity"   => 1,
        "attributes" => [
            ["key" => "Student Name", "value" => $state["Student Name"]     ?? ""],
            ["key" => "School Name",  "value" => $state["School Name"]      ?? ""],
            ["key" => "Degree",       "value" => $state["Degree Selection"] ?? ""],
            ["key" => "Major",        "value" => $state["Major/Field"]      ?? ""],
            ["key" => "Delivery",     "value" => $state["Delivery Option"]  ?? ""],
        ],
    ]
];

// Upgrades — sirf selected hone par add hoga
if (!empty($state["Diploma Cover"]) && $state["Diploma Cover"] !== "None") {
    $lineItems[] = [
        "merchandiseId"  => "gid://shopify/ProductVariant/" . $VARIANT_IDS["cover"],
        "quantity"   => 1,
        "attributes" => [
            ["key" => "Cover Type", "value" => $state["Diploma Cover"]],
        ],
    ];
}

if (!empty($state["Emblem Upgrade"]) && $state["Emblem Upgrade"] !== "No Upgrade") {
    $lineItems[] = [
        "merchandiseId"  => "gid://shopify/ProductVariant/" . $VARIANT_IDS["emblem"],
        "quantity"   => 1,
        "attributes" => [
            ["key" => "Emblem Type", "value" => $state["Emblem Upgrade"]],
        ],
    ];
}

if (!empty($state["Proofing Selection"]) && $state["Proofing Selection"] !== "No Proof") {
    $lineItems[] = [
        "merchandiseId"  => "gid://shopify/ProductVariant/" . $VARIANT_IDS["proofing"],
        "quantity"   => 1,
        "attributes" => [
            ["key" => "Proofing", "value" => $state["Proofing Selection"]],
        ],
    ];
}

// GraphQL mutation — Storefront API se cart banao
$mutation = '
    mutation cartCreate($input: CartInput!) {
        cartCreate(input: $input) {
            cart {
                checkoutUrl
            }
            userErrors {
                field
                message
            }
        }
    }
';

$payload = json_encode([
    "query"     => $mutation,
    "variables" => [
        "input" => [
            "lines" => $lineItems
        ]
    ]
]);

$ch = curl_init("https://{$SHOP}/api/2024-10/graphql.json");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/json",
    "X-Shopify-Storefront-Access-Token: {$STOREFRONT_TOKEN}",
]);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);

$response = curl_exec($ch);
curl_close($ch);

// TEMPORARY DEBUG - baad mein hata dena
// echo json_encode([
//     "debug_raw" => json_decode($response, true),
//     "debug_token_set" => !empty($STOREFRONT_TOKEN),
//     "debug_shop" => $SHOP
// ]);
// exit;

$data   = json_decode($response, true);
$cart   = $data["data"]["cartCreate"]["cart"]       ?? null;
$errors = $data["data"]["cartCreate"]["userErrors"] ?? [];

if (!empty($errors)) {
    echo json_encode(["success" => false, "errors" => $errors]);
    exit;
}

if ($cart && isset($cart["checkoutUrl"])) {
    echo json_encode([
        "success"      => true,
        "checkout_url" => $cart["checkoutUrl"]
    ]);
} else {
    echo json_encode([
        "success" => false,
        "error"   => "No checkout URL returned",
        "raw"     => $data
    ]);
}