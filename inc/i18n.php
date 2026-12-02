<?php
/**
 * Ko'p tilli tizim (UZ / RU / EN) — Zero-dependency i18n moduli
 */

if (!defined('ABSPATH')) {
    exit;
}

function jl_supported_langs() {
    return ['en'];
}

function jl_get_lang() {
    return 'en';
}

function jl_lang_url($target_lang) {
    $current = (is_ssl() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1') . ($_SERVER['REQUEST_URI'] ?? '/');
    return remove_query_arg('lang', $current);
}

function jl_t($key) {
    static $dict = null;
    if ($dict === null) {
        $dict = [
            // Topbar & Header
            'topbar_1' => [
                'uz' => '585 & 750 Proba sertifikatlangan tillo buyumlar',
                'ru' => 'Сертифицированные золотые украшения 585 и 750 пробы',
                'en' => 'Certified 585 & 750 Hallmark Gold Jewellery',
            ],
            'topbar_2' => [
                'uz' => 'Complimentary insured express delivery',
                'ru' => 'Complimentary insured express delivery',
                'en' => 'Complimentary insured express delivery',
            ],
            'nav_catalog' => [
                'uz' => 'Katalog',
                'ru' => 'Каталог',
                'en' => 'Catalog',
            ],
            'nav_find_store' => [
                'uz' => 'Do‘kon topish',
                'ru' => 'Найти магазин',
                'en' => 'Find a Store',
            ],
            'brand_sub_default' => [
                'uz' => 'ZARGARLIK ONLAYN DO‘KONI',
                'ru' => 'ЮВЕЛИРНЫЙ ИНТЕРНЕТ-МАГАЗИН',
                'en' => 'FINE JEWELLERY BOUTIQUE',
            ],
            'wishlist' => [
                'uz' => 'Sevimlilar',
                'ru' => 'Избранное',
                'en' => 'Wishlist',
            ],
            'cart' => [
                'uz' => 'Savatcha',
                'ru' => 'Корзина',
                'en' => 'Cart',
            ],
            'login' => [
                'uz' => 'Kirish',
                'ru' => 'Войти',
                'en' => 'Sign in',
            ],

            // Categories
            'cat_all' => [
                'uz' => 'Barcha taqinchoqlar',
                'ru' => 'Все украшения',
                'en' => 'All Jewellery',
            ],
            'cat_rings' => [
                'uz' => 'Rings',
                'ru' => 'Кольца',
                'en' => 'Rings',
            ],
            'cat_earrings' => [
                'uz' => 'Earrings',
                'ru' => 'Серьги',
                'en' => 'Earrings',
            ],
            'cat_bracelets' => [
                'uz' => 'Bracelets',
                'ru' => 'Браслеты',
                'en' => 'Bracelets',
            ],
            'cat_pendants' => [
                'uz' => 'Pendants',
                'ru' => 'Подвески',
                'en' => 'Pendants',
            ],
            'cat_chains' => [
                'uz' => 'Chains',
                'ru' => 'Цепочки',
                'en' => 'Chains',
            ],
            'cat_accessories' => [
                'uz' => 'Accessories',
                'ru' => 'Аксессуары',
                'en' => 'Accessories',
            ],
            'cat_watches' => [
                'uz' => 'Watches',
                'ru' => 'Часы',
                'en' => 'Watches',
            ],

            // Category Hero Descriptions
            'cat_desc_rings' => [
                'uz' => 'Timeless symbols of love and elegance. Handcrafted 585 and 750 gold and diamond rings.',
                'ru' => 'Символ незабываемых моментов и вечной любви. Золотые и бриллиантовые кольца 585 и 750 пробы ручной работы.',
                'en' => 'Timeless symbols of love and elegance. Handcrafted 585 and 750 gold and diamond rings.',
            ],
            'cat_desc_earrings' => [
                'uz' => 'Refined gold and gemstone earrings crafted to illuminate both everyday looks and evening occasions.',
                'ru' => 'Изящные золотые серьги с камнями и без для повседневного стиля и торжественных вечеров.',
                'en' => 'Refined gold and gemstone earrings crafted to illuminate both everyday looks and evening occasions.',
            ],
            'cat_desc_bracelets' => [
                'uz' => 'Sculpted gold bangles and gemstone bracelets designed to accentuate effortless sophistication.',
                'ru' => 'Коллекция золотых жёстких браслетов и моделей с драгоценными камнями для безупречного образа.',
                'en' => 'Sculpted gold bangles and gemstone bracelets designed to accentuate effortless sophistication.',
            ],
            'cat_desc_pendants' => [
                'uz' => 'Meaningful 585 and 750 gold pendants crafted with luminous stones and delicate proportions.',
                'ru' => 'Элегантные золотые подвески 585 и 750 пробы с глубоким смыслом и благородным сиянием.',
                'en' => 'Meaningful 585 and 750 gold pendants crafted with luminous stones and delicate proportions.',
            ],
            'cat_desc_chains' => [
                'uz' => 'Classic and contemporary gold chains engineered for lasting strength and mirror-like lustre.',
                'ru' => 'Классические и современные золотые цепочки с надёжным плетением и зеркальным блеском.',
                'en' => 'Classic and contemporary gold chains engineered for lasting strength and mirror-like lustre.',
            ],
            'cat_desc_accessories' => [
                'uz' => 'Precious jewellery accessories and luxury gift sets designed to complete your look.',
                'ru' => 'Благородные ювелирные аксессуары и подарочные наборы для завершения вашего стиля.',
                'en' => 'Precious jewellery accessories and luxury gift sets designed to complete your look.',
            ],
            'cat_desc_watches' => [
                'uz' => '585 va 750 probali oltin korpusli, briliant va qimmatbaho toshlar bilan bezatilgan shveytsariya uslubidagi soatlar.',
                'ru' => 'Швейцарские золотые часы 585 и 750 пробы, украшенные бриллиантами и драгоценными камнями.',
                'en' => 'Swiss-inspired 585 and 750 gold dress watches, diamond-bezel timepieces, and heirloom chronographs.',
            ],

            // Editorial Showcase
            'ed_world_prefix' => [
                'uz' => 'olamiga xush kelibsiz',
                'ru' => 'Добро пожаловать в мир',
                'en' => 'Enter the world of',
            ],
            'ed_world_mode' => [
                'uz' => 'suffix',
                'ru' => 'prefix',
                'en' => 'prefix',
            ],
            'story1_title' => [
                'uz' => '“Haqiqiy <em>qimmatbaho</em> sovg‘a”',
                'ru' => '«Подарок, который <em>имеет значение</em>»',
                'en' => '“A Gift That <em>Matters</em>”',
            ],
            'story1_sub' => [
                'uz' => 'Briliant va tillo uzuklar kolleksiyasi',
                'ru' => 'Сила бриллиантовых и золотых колец',
                'en' => 'Power of diamond jewellery',
            ],
            'story2_title' => [
                'uz' => '“Ichki kuch va <em>nafislik</em>”',
                'ru' => '«Моя сила — <em>внутри</em>»',
                'en' => '“I am the strength from <em>within</em>”',
            ],
            'story2_sub' => [
                'uz' => 'Yangi Burgundy & Granat kolleksiyasi',
                'ru' => 'Новая коллекция Гранат и Бордо',
                'en' => 'New Burgundy & Garnet Collection',
            ],
            'story3_title' => [
                'uz' => '“Har doim <em>bosh rolda</em>”',
                'ru' => '«Я всегда играю <em>главную роль</em>»',
                'en' => '“I always play the <em>leading role</em>”',
            ],
            'story3_sub' => [
                'uz' => 'Oqshom va tantanali ziraklar',
                'ru' => 'Вечерняя коллекция серёг',
                'en' => 'Scarlet Evening Collection',
            ],
            'ed_top_col' => [
                'uz' => '<em>Top</em> kolleksiyalar',
                'ru' => '<em>Топ</em> коллекции',
                'en' => '<em>Our top</em> collections',
            ],
            'collection_word' => [
                'uz' => 'Kolleksiya',
                'ru' => 'Коллекция',
                'en' => 'Collection',
            ],
            'buy_now' => [
                'uz' => 'SOTIB OLISH',
                'ru' => 'КУПИТЬ СЕЙЧАС',
                'en' => 'BUY NOW',
            ],
            'ed_inspired' => [
                'uz' => '<em>Ilhomlaning</em>',
                'ru' => '<em>Вдохновляйтесь</em>',
                'en' => '<em>Get inspired</em>',
            ],
            'tab_all' => [
                'uz' => 'BARCHASI',
                'ru' => 'ВСЕ',
                'en' => 'ALL',
            ],
            'stores_suffix' => [
                'uz' => 'Salonlari',
                'ru' => 'Салоны',
                'en' => 'Stores',
            ],
            'stores_desc' => [
                'uz' => 'Jonli tanlash va taqib ko‘rishni afzal ko‘rasizmi? Eng yaqin zargarlik salonimizga tashrif buyuring — sizni kutamiz!',
                'ru' => 'Предпочитаете выбирать украшения вживую? Посетите ближайший ювелирный салон — мы ждём вас!',
                'en' => 'Prefer in-person shopping? Visit your nearest jewellery boutique — we are waiting for you!',
            ],
            'stores_btn' => [
                'uz' => 'SALON TOPISH',
                'ru' => 'НАЙТИ САЛОН',
                'en' => 'FIND A STORE',
            ],
            'back_to_top' => [
                'uz' => 'Yuqoriga qaytish',
                'ru' => 'Наверх',
                'en' => 'Back to the top',
            ],
            'trust1_title' => [
                'uz' => '30 kunlik kafolat',
                'ru' => '30 дней на обмен',
                'en' => '30-day exchange',
            ],
            'trust1_desc' => [
                'uz' => '30 kun ichida qulay almashtirish imkoniyati',
                'ru' => 'Удобный обмен и возврат в течение 30 дней',
                'en' => 'Easy exchange and return within 30 days',
            ],
            'trust2_title' => [
                'uz' => 'Bepul yetkazib berish',
                'ru' => 'Бесплатная доставка',
                'en' => 'Free insured delivery',
            ],
            'trust2_desc' => [
                'uz' => 'O‘zbekiston bo‘ylab sug‘urtalangan maxsus kuryer',
                'ru' => 'Застрахованный курьер по всему Узбекистану',
                'en' => 'Insured courier delivery across Uzbekistan',
            ],
            'trust3_title' => [
                'uz' => 'Mualliflik dizayni',
                'ru' => 'Авторский дизайн',
                'en' => 'Signature collections',
            ],
            'trust3_desc' => [
                'uz' => 'Zargarlarimizning eksklyuziv kolleksiyalari',
                'ru' => 'Эксклюзивные ювелирные коллекции бренда',
                'en' => 'Exclusive signature collections crafted in-house',
            ],
            'trust4_title' => [
                'uz' => 'Rasmiy sertifikat',
                'ru' => 'Сертификат качества',
                'en' => 'Quality Certificates',
            ],
            'trust4_desc' => [
                'uz' => '585 & 750 Proba davlat tamg‘asi va sifat kafolati',
                'ru' => 'Государственное клеймо 585 и 750 пробы и гарантия',
                'en' => 'Official 585 & 750 hallmark & authenticity guarantee',
            ],

            // Buyback, Search & Product Cards
            'buyback_eyebrow' => [
                'uz' => 'Bugungi qabul kursi',
                'ru' => 'Курс приёма сегодня',
                'en' => 'Today’s buyback rate',
            ],
            'buyback_title' => [
                'uz' => 'Qayta xarid narxlari',
                'ru' => 'Цены выкупа золота',
                'en' => 'Gold Buyback Rates',
            ],
            'buyback_gold_1g' => [
                'uz' => '1 g oltin',
                'ru' => '1 г золота',
                'en' => '1 g gold',
            ],
            'proba_word' => [
                'uz' => 'proba',
                'ru' => 'проба',
                'en' => 'hallmark',
            ],
            'buyback_note_999' => [
                'uz' => 'Bugungi qabul narxi',
                'ru' => 'Цена приёма сегодня',
                'en' => 'Today’s intake rate',
            ],
            'buyback_note_585' => [
                'uz' => 'Amaldagi qayta xarid narxi',
                'ru' => 'Действующий курс выкупа',
                'en' => 'Current buyback rate',
            ],
            'search_placeholder' => [
                'uz' => 'Katalogdan taqinchoq, proba yoki artikul bo‘yicha qidirish...',
                'ru' => 'Поиск украшений по названию, пробе или артикулу...',
                'en' => 'Search jewellery by name, hallmark or SKU...',
            ],
            'view_details' => [
                'uz' => 'Batafsil ma’lumot →',
                'ru' => 'Подробнее →',
                'en' => 'View details →',
            ],
            'add_to_cart' => [
                'uz' => 'Savatga qo‘shish',
                'ru' => 'В корзину',
                'en' => 'Add to cart',
            ],
            'rotate_360' => [
                'uz' => '360° Aylantirish',
                'ru' => '360° Вращение',
                'en' => '360° Rotate',
            ],
            'click_360' => [
                'uz' => '360° aylantirish uchun bosing',
                'ru' => 'Нажмите для вращения 360°',
                'en' => 'Click to rotate 360°',
            ],
            'sku_label' => [
                'uz' => 'Artikul',
                'ru' => 'Артикул',
                'en' => 'SKU',
            ],
            'specs_title' => [
                'uz' => 'Xususiyatlari',
                'ru' => 'Характеристики',
                'en' => 'Specifications',
            ],
            'spec_weight' => [
                'uz' => 'OG‘IRLIGI',
                'ru' => 'ВЕС',
                'en' => 'WEIGHT',
            ],
            'spec_proba' => [
                'uz' => 'PROBA',
                'ru' => 'ПРОБА',
                'en' => 'HALLMARK',
            ],
            'spec_stone' => [
                'uz' => 'TOSH',
                'ru' => 'ВСТАВКА',
                'en' => 'STONE',
            ],
            'spec_material' => [
                'uz' => 'MATERIAL',
                'ru' => 'МАТЕРИАЛ',
                'en' => 'MATERIAL',
            ],
            'spec_sku' => [
                'uz' => 'ARTIKUL',
                'ru' => 'АРТИКУЛ',
                'en' => 'SKU',
            ],
            'spec_avail' => [
                'uz' => 'MAVJUDLIGI',
                'ru' => 'НАЛИЧИЕ',
                'en' => 'AVAILABILITY',
            ],
            'in_stock' => [
                'uz' => 'SOTUVDA BOR',
                'ru' => 'В НАЛИЧИИ',
                'en' => 'IN STOCK',
            ],
            'on_order' => [
                'uz' => 'BUYURTMA ASOSIDA',
                'ru' => 'ПОД ЗАКАЗ',
                'en' => 'MADE TO ORDER',
            ],
            'about_piece' => [
                'uz' => 'Mahsulot haqida batafsil',
                'ru' => 'Подробное описание',
                'en' => 'About this piece',
            ],
            'delivery_title' => [
                'uz' => 'Yetkazib berish haqida ma’lumot',
                'ru' => 'Информация о доставке',
                'en' => 'Delivery Information',
            ],
            'pickup_title' => [
                'uz' => 'O‘zingiz olib ketish',
                'ru' => 'Самовывоз из салона',
                'en' => 'Boutique Pickup',
            ],
            'pickup_desc' => [
                'uz' => 'Menejer tasdiqlaganidan so‘ng salonimizdan olib keting:',
                'ru' => 'Заберите изделие в нашем салоне после подтверждения менеджером:',
                'en' => 'Collect from our boutique after manager confirmation:',
            ],
            'courier_title' => [
                'uz' => 'O‘zbekiston bo‘ylab yetkazib berish',
                'ru' => 'Доставка по Узбекистану',
                'en' => 'Delivery across Uzbekistan',
            ],
            'courier_desc' => [
                'uz' => 'Buyurtma rasmiylashtirilganda sug‘urtalangan maxsus kuryer xizmati (1–2 ish kuni) kelishiladi.',
                'ru' => 'Застрахованная курьерская доставка (1–2 рабочих дня) согласовывается при оформлении заказа.',
                'en' => 'Insured specialist courier delivery (1–2 business days) arranged upon checkout.',
            ],
            'currency_label' => [
                'uz' => 'USD',
                'ru' => 'USD',
                'en' => 'USD',
            ],
            'qty_pcs' => [
                'uz' => 'dona',
                'ru' => 'шт.',
                'en' => 'pcs',
            ],

            // Footer
            'footer_tagline' => [
                'uz' => 'Toshkentdagi premium tilla taqinchoqlar va qimmatbaho toshli zargarlik buyumlari do‘koni.',
                'ru' => 'Премиальный ювелирный магазин золотых украшений и изделий с драгоценными камнями в Ташкенте.',
                'en' => 'Luxury gold and gemstone jewellery boutique in Tashkent, Uzbekistan.',
            ],
            'footer_col1' => [
                'uz' => 'Xaridorlar uchun',
                'ru' => 'Покупателям',
                'en' => 'For Customers',
            ],
            'footer_col2' => [
                'uz' => 'Xizmatlar',
                'ru' => 'Услуги',
                'en' => 'Services',
            ],
            'footer_col3' => [
                'uz' => 'Ma’lumot',
                'ru' => 'Информация',
                'en' => 'Information',
            ],
            'footer_buyback' => [
                'uz' => 'Oltin qayta xaridi',
                'ru' => 'Скупка золота',
                'en' => 'Gold Buyback',
            ],
            'footer_diamonds' => [
                'uz' => 'Briliantli taqinchoqlar',
                'ru' => 'Украшения с бриллиантами',
                'en' => 'Diamond Jewellery',
            ],
            'footer_about' => [
                'uz' => 'Brend haqida',
                'ru' => 'О бренде',
                'en' => 'About Brand',
            ],
            'footer_delivery' => [
                'uz' => 'Yetkazib berish va to‘lov',
                'ru' => 'Доставка и оплата',
                'en' => 'Delivery & Payment',
            ],
            'footer_terms' => [
                'uz' => 'Ommaviy oferta',
                'ru' => 'Публичная оферта',
                'en' => 'Terms & Conditions',
            ],
            'footer_rights' => [
                'uz' => 'rasmiy onlayn do‘koni',
                'ru' => 'официальный интернет-магазин',
                'en' => 'official online boutique',
            ],

            // Cart & Checkout Page UI
            'page_cart' => [
                'uz' => 'Savatcha',
                'ru' => 'Корзина',
                'en' => 'Shopping Cart',
            ],
            'page_checkout' => [
                'uz' => 'Buyurtmani rasmiylashtirish',
                'ru' => 'Оформление заказа',
                'en' => 'Checkout',
            ],
            'page_myaccount' => [
                'uz' => 'Shaxsiy kabinet',
                'ru' => 'Личный кабинет',
                'en' => 'My Account',
            ],
            'back_to_catalog' => [
                'uz' => '← Katalogga qaytish',
                'ru' => '← Вернуться в каталог',
                'en' => '← Continue shopping',
            ],
            'cart_trust_note' => [
                'uz' => '585 & 750 Proba davlat kafolati • Sug‘urtalangan yetkazib berish',
                'ru' => 'Государственная гарантия 585 и 750 пробы • Застрахованная доставка',
                'en' => 'Official 585 & 750 hallmark guarantee • Insured courier delivery',
            ],
            'store_address_default' => [
                'uz' => '100097, O‘zbekiston, Toshkent shahri, Chilonzor tumani, 50-uy',
                'ru' => '100097, Узбекистан, г. Ташкент, Чиланзарский район, д. 50',
                'en' => '50 Chilonzor District, Tashkent 100097, Uzbekistan',
            ],
            'weight_unit' => [
                'uz' => 'g',
                'ru' => 'г',
                'en' => 'g',
            ],
        ];
    }

    $lang = jl_get_lang();
    if (isset($dict[$key][$lang])) {
        return $dict[$key][$lang];
    }
    return isset($dict[$key]['uz']) ? $dict[$key]['uz'] : $key;
}

function jl_translate_attr_value($val) {
    $lang = jl_get_lang();
    if ($lang === 'uz') {
        return $val;
    }
    $map = [
        'Oq fianit'                 => ['ru' => 'Белый фианит', 'en' => 'White cubic zirconia'],
        'Toshsiz'                   => ['ru' => 'Без вставок', 'en' => 'No stone'],
        'Mayda fianit'              => ['ru' => 'Мелкие фианиты', 'en' => 'Pavé cubic zirconia'],
        'Tabiiy sapfir va briliant' => ['ru' => 'Натуральный сапфир и бриллианты', 'en' => 'Natural sapphire & diamonds'],
        'Tabiiy sapfir'             => ['ru' => 'Натуральный сапфир', 'en' => 'Natural sapphire'],
        'Tabiiy briliant'           => ['ru' => 'Натуральный бриллиант', 'en' => 'Natural diamond'],
        'Brilliant'                 => ['ru' => 'Бриллиант', 'en' => 'Natural diamond'],
        'Tabiiy rubin'              => ['ru' => 'Натуральный рубин', 'en' => 'Natural ruby'],
        'Tabiiy zumrad'             => ['ru' => 'Натуральный изумруд', 'en' => 'Natural emerald'],
        'Ametist'                   => ['ru' => 'Аметист', 'en' => 'Amethyst'],
        'Qora oniks'                => ['ru' => 'Чёрный оникс', 'en' => 'Black onyx'],
        'Moviy topaz'               => ['ru' => 'Голубой топаз', 'en' => 'Blue topaz'],
        'Tabiiy marvarid'           => ['ru' => 'Натуральный жемчуг', 'en' => 'Natural pearl'],
        'Sariq oltin'               => ['ru' => 'Жёлтое золото', 'en' => 'Yellow gold'],
        'Oq oltin'                  => ['ru' => 'Белое золото', 'en' => 'White gold'],
        'Qizil oltin'               => ['ru' => 'Розовое золото', 'en' => 'Rose gold'],
        'Baxmal va oltin'           => ['ru' => 'Бархат и золото', 'en' => 'Velvet & gold'],
    ];
    return isset($map[$val][$lang]) ? $map[$val][$lang] : $val;
}

function jl_get_product_i18n_data($sku, $target_lang = null) {
    if (!$sku) {
        return null;
    }
    $lang = $target_lang ?: jl_get_lang();
    if (!in_array($lang, ['en', 'uz', 'ru'], true)) {
        $lang = 'en';
    }

    static $db_map = null;
    if ($db_map === null) {
        global $wpdb;
        $db_map = [];
        if (function_exists('jl_db_table')) {
            $table = jl_db_table('product_meta');
            $rows  = $wpdb->get_results("SELECT sku, name_en, name_uz, name_ru, short_en, short_uz, short_ru, desc_en, desc_uz, desc_ru FROM {$table}", ARRAY_A);
            if (is_array($rows)) {
                foreach ($rows as $r) {
                    $db_map[$r['sku']] = $r;
                }
            }
        }
    }

    if (!isset($db_map[$sku])) {
        return null;
    }

    $row = $db_map[$sku];
    return [
        'name'  => $row['name_' . $lang] ?: ($row['name_en'] ?: ''),
        'short' => $row['short_' . $lang] ?: ($row['short_en'] ?: ''),
        'desc'  => $row['desc_' . $lang] ?: ($row['desc_en'] ?: ''),
    ];
}

function jl_get_cart_i18n_js() {
    $lang = jl_get_lang();
    $strings = [
        'uz' => [
            'PRODUCT'               => 'MAHSULOT',
            'TOTAL'                 => 'JAMI',
            'CART TOTALS'           => 'SAVATCHA JAMI',
            'Add coupons'           => 'Promokod qo‘shish',
            'Enter code'            => 'Promokodni kiriting',
            'Apply'                 => 'Qo‘llash',
            'Subtotal'              => 'Mahsulotlar summasi',
            'Estimated total'       => 'Jami to‘lov',
            'Proceed to Checkout'   => 'Buyurtmani rasmiylashtirish',
            'Remove item'           => 'O‘chirish',
            'Your cart is currently empty!' => 'Savatchangiz hozircha bo‘sh!',
            'New in store'          => 'Yangi taqinchoqlar',
            'Browse store'          => 'Katalogga o‘tish',
            'Place Order'           => 'Buyurtmani tasdiqlash',
            'Order summary'         => 'Buyurtma tarkibi',
            'Contact information'   => 'Aloqa ma’lumotlari',
            'Billing address'       => 'Yetkazib berish manzili',
            'Payment options'       => 'To‘lov usuli',
            'Free'                  => 'Bepul',
            'Shipping'              => 'Yetkazib berish',
            'Return to Cart'        => '← Savatchaga qaytish',
            'Delivery'              => 'Yetkazib berish',
            'Shipping address'      => 'Yetkazib berish manzili',
            'Add a note to your order' => 'Buyurtma uchun izoh qoldirish',
            'Use same address for billing' => 'To‘lov uchun ham shu manzildan foydalanish',
            'Use a different billing address' => 'Boshqa to‘lov manzilini kiritish',
            'Log in'                => 'Kirish',
            'First name'            => 'Ism',
            'Last name'             => 'Familiya',
            'Address'               => 'Manzil',
            'City'                  => 'Shahar',
            'Phone'                 => 'Telefon',
            'Email address'         => 'Email manzil',
            'Postal code'           => 'Pochta indeksi',
            'Country/Region'        => 'Mamlakat',
        ],
        'ru' => [
            'PRODUCT'               => 'ТОВАР',
            'TOTAL'                 => 'ИТОГО',
            'CART TOTALS'           => 'ИТОГО К ОПЛАТЕ',
            'Add coupons'           => 'Добавить промокод',
            'Enter code'            => 'Введите промокод',
            'Apply'                 => 'Применить',
            'Subtotal'              => 'Сумма товаров',
            'Estimated total'       => 'Общая сумма',
            'Proceed to Checkout'   => 'Оформить заказ',
            'Remove item'           => 'Удалить',
            'Your cart is currently empty!' => 'Ваша корзина пока пуста!',
            'New in store'          => 'Новые поступления',
            'Browse store'          => 'Перейти в каталог',
            'Place Order'           => 'Подтвердить заказ',
            'Order summary'         => 'Состав заказа',
            'Contact information'   => 'Контактные данные',
            'Billing address'       => 'Адрес доставки',
            'Payment options'       => 'Способ оплаты',
            'Free'                  => 'Бесплатно',
            'Shipping'              => 'Доставка',
            'Return to Cart'        => '← Вернуться в корзину',
            'Delivery'              => 'Доставка',
            'Shipping address'      => 'Адрес доставки',
            'Add a note to your order' => 'Добавить комментарий к заказу',
            'Use same address for billing' => 'Использовать тот же адрес для оплаты',
            'Use a different billing address' => 'Указать другой адрес для оплаты',
            'Log in'                => 'Войти',
            'First name'            => 'Имя',
            'Last name'             => 'Фамилия',
            'Address'               => 'Адрес',
            'City'                  => 'Город',
            'Phone'                 => 'Телефон',
            'Email address'         => 'Эл. почта',
            'Postal code'           => 'Почтовый индекс',
            'Country/Region'        => 'Страна / Регион',
        ],
        'en' => [
            'PRODUCT'               => 'PRODUCT',
            'TOTAL'                 => 'TOTAL',
            'CART TOTALS'           => 'CART TOTALS',
            'Add coupons'           => 'Add coupons',
            'Enter code'            => 'Enter code',
            'Apply'                 => 'Apply',
            'Subtotal'              => 'Subtotal',
            'Estimated total'       => 'Estimated total',
            'Proceed to Checkout'   => 'Proceed to Checkout',
            'Remove item'           => 'Remove',
            'Your cart is currently empty!' => 'Your cart is currently empty!',
            'New in store'          => 'New in store',
            'Browse store'          => 'Browse store',
            'Place Order'           => 'Place Order',
            'Order summary'         => 'Order summary',
            'Contact information'   => 'Contact information',
            'Billing address'       => 'Delivery address',
            'Payment options'       => 'Payment options',
            'Free'                  => 'Free',
            'Shipping'              => 'Shipping',
            'Return to Cart'        => '← Return to Cart',
            'Delivery'              => 'Delivery',
            'Shipping address'      => 'Shipping address',
            'Add a note to your order' => 'Add a note to your order',
            'Use same address for billing' => 'Use same address for billing',
            'Use a different billing address' => 'Use a different billing address',
            'Log in'                => 'Log in',
            'First name'            => 'First name',
            'Last name'             => 'Last name',
            'Address'               => 'Address',
            'City'                  => 'City',
            'Phone'                 => 'Phone',
            'Email address'         => 'Email address',
            'Postal code'           => 'Postal code',
            'Country/Region'        => 'Country/Region',
        ],
    ];

    $products_map = [];
    if (function_exists('WC') && WC()->cart) {
        foreach (WC()->cart->get_cart() as $cart_item) {
            $p = isset($cart_item['data']) ? $cart_item['data'] : null;
            if (!$p) continue;
            $sku = $p->get_sku();
            if (!$sku) continue;
            $tr = jl_get_product_i18n_data($sku, $lang);
            $uz = jl_get_product_i18n_data($sku, 'uz');
            if ($tr) {
                $products_map[] = [
                    'url'     => $p->get_permalink(),
                    'name'    => $tr['name'],
                    'short'   => $tr['short'],
                    'uzName'  => $uz ? $uz['name'] : $p->get_name(),
                    'uzShort' => $uz ? $uz['short'] : wp_strip_all_tags($p->get_short_description()),
                ];
            }
        }
    }

    return [
        'strings'   => isset($strings[$lang]) ? $strings[$lang] : $strings['uz'],
        'products'  => $products_map,
        'trustNote' => jl_t('cart_trust_note'),
        'backLabel' => jl_t('back_to_catalog'),
        'shopUrl'   => function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/'),
    ];
}

// Mahsulot va Cart/Checkout sahifa sarlavhalarini tarjima qilish
add_filter('woocommerce_product_get_name', 'jl_i18n_product_name', 15, 2);
add_filter('the_title', 'jl_i18n_post_title', 15, 2);
function jl_i18n_product_name($name, $product) {
    if (is_admin() || !$product) {
        return $name;
    }
    $data = jl_get_product_i18n_data($product->get_sku());
    return ($data && isset($data['name'])) ? $data['name'] : $name;
}
function jl_i18n_post_title($title, $post_id = 0) {
    if (is_admin() || !$post_id) {
        return $title;
    }
    static $cache = [];
    if (isset($cache[$post_id])) {
        return $cache[$post_id] !== false ? $cache[$post_id] : $title;
    }
    $type = get_post_type($post_id);
    if ($type === 'product') {
        $sku  = get_post_meta($post_id, '_sku', true);
        $data = $sku ? jl_get_product_i18n_data($sku) : null;
        $resolved = ($data && isset($data['name'])) ? $data['name'] : false;
        $cache[$post_id] = $resolved;
        return $resolved !== false ? $resolved : $title;
    }
    if ($type === 'page' && function_exists('wc_get_page_id')) {
        if ((int) $post_id === (int) wc_get_page_id('cart')) return ($cache[$post_id] = jl_t('page_cart'));
        if ((int) $post_id === (int) wc_get_page_id('checkout')) return ($cache[$post_id] = jl_t('page_checkout'));
        if ((int) $post_id === (int) wc_get_page_id('myaccount')) return ($cache[$post_id] = jl_t('page_myaccount'));
    }
    $cache[$post_id] = false;
    return $title;
}

add_filter('woocommerce_product_get_short_description', 'jl_i18n_product_short', 15, 2);
add_filter('woocommerce_short_description', 'jl_i18n_wc_short_desc', 15, 1);
function jl_i18n_product_short($desc, $product) {
    if (is_admin() || !$product) {
        return $desc;
    }
    $data = jl_get_product_i18n_data($product->get_sku());
    return ($data && isset($data['short'])) ? $data['short'] : $desc;
}
function jl_i18n_wc_short_desc($desc) {
    if (is_admin()) {
        return $desc;
    }
    global $product;
    if ($product) {
        $data = jl_get_product_i18n_data($product->get_sku());
        if ($data && isset($data['short'])) {
            return wpautop($data['short']);
        }
    }
    return $desc;
}

add_filter('woocommerce_product_get_description', 'jl_i18n_product_desc', 15, 2);
add_filter('the_content', 'jl_i18n_the_content_product', 15);
function jl_i18n_product_desc($desc, $product) {
    if (is_admin() || !$product) {
        return $desc;
    }
    $data = jl_get_product_i18n_data($product->get_sku());
    return ($data && isset($data['desc'])) ? $data['desc'] : $desc;
}
function jl_i18n_the_content_product($content) {
    if (is_admin() || !function_exists('is_product') || !is_product()) {
        return $content;
    }
    global $product;
    if ($product && is_object($product)) {
        $data = jl_get_product_i18n_data($product->get_sku());
        if ($data && isset($data['desc'])) {
            return wpautop($data['desc']);
        }
    }
    return $content;
}

// Hujjat <title> sarlavhasini ham tarjima qilish
add_filter('single_post_title', 'jl_i18n_single_post_title', 15, 2);
function jl_i18n_single_post_title($title, $post = null) {
    if ($post && isset($post->ID)) {
        return jl_i18n_post_title($title, $post->ID);
    }
    return $title;
}

// WooCommerce Additional Information jadvalidagi atribut nomlari, qiymatlari va vazn birligini tarjima qilish
add_filter('woocommerce_attribute_label', 'jl_i18n_attr_label', 15, 2);
function jl_i18n_attr_label($label, $name = '') {
    if (is_admin()) return $label;
    $lower = mb_strtolower($label);
    if ($lower === 'proba') return ucfirst(mb_strtolower(jl_t('spec_proba')));
    if ($lower === 'tosh') return ucfirst(mb_strtolower(jl_t('spec_stone')));
    if ($lower === 'material') return ucfirst(mb_strtolower(jl_t('spec_material')));
    return $label;
}

add_filter('woocommerce_attribute', 'jl_i18n_attr_values', 15, 3);
function jl_i18n_attr_values($value_html, $attribute = null, $values = []) {
    if (is_admin()) return $value_html;
    if (!empty($values) && is_array($values)) {
        $translated = array_map('jl_translate_attr_value', $values);
        return wpautop(wptexturize(implode(', ', $translated)));
    }
    return $value_html;
}

add_filter('woocommerce_format_weight', 'jl_i18n_format_weight', 15, 2);
function jl_i18n_format_weight($weight_string, $weight) {
    if ('' === $weight || null === $weight) return $weight_string;
    return wc_format_localized_decimal($weight) . ' ' . jl_t('weight_unit');
}

add_action('init', function () {
    remove_action('woocommerce_before_shop_loop', 'woocommerce_result_count', 20);
    add_action('woocommerce_before_shop_loop', 'jl_render_translated_result_count', 20);
}, 25);

function jl_render_translated_result_count() {
    if (!function_exists('wc_get_loop_prop') || !wc_get_loop_prop('is_paginated') || !woocommerce_products_will_display()) {
        return;
    }
    $total = (int) wc_get_loop_prop('total');
    $lang  = jl_get_lang();
    if ($lang === 'uz') {
        $text = $total === 1 ? '1 ta mahsulot ko‘rsatilmoqda' : sprintf('Barcha %d ta mahsulot ko‘rsatilmoqda', $total);
    } elseif ($lang === 'ru') {
        $text = $total === 1 ? 'Показан 1 товар' : sprintf('Показаны все %d товаров', $total);
    } else {
        $text = $total === 1 ? 'Showing the single result' : sprintf('Showing all %d results', $total);
    }
    echo '<p class="woocommerce-result-count" role="status" aria-relevant="all">' . esc_html($text) . '</p>';
}

// ngettext va ngettext_with_context filtrlari faqat EN bo'lmaganda ulanadi (minglab ortiqcha callback oldini olish)
if (jl_get_lang() !== 'en') {
    add_filter('ngettext', 'jl_i18n_woocommerce_ngettext', 20, 5);
    add_filter('ngettext_with_context', 'jl_i18n_woocommerce_ngettext_ctx', 20, 6);
}
function jl_i18n_woocommerce_ngettext_ctx($translation, $single, $plural, $number, $context, $domain) {
    return jl_i18n_woocommerce_ngettext($translation, $single, $plural, $number, $domain);
}
function jl_i18n_woocommerce_ngettext($translation, $single, $plural, $number, $domain) {
    if (is_admin()) return $translation;
    $lang = jl_get_lang();

    if ($single === 'Showing the single result' || $plural === 'Showing all %d results') {
        if ($lang === 'uz') return $number === 1 ? '1 ta natija ko‘rsatilmoqda' : 'Barcha %d ta mahsulot ko‘rsatilmoqda';
        if ($lang === 'ru') return $number === 1 ? 'Показан 1 товар' : 'Показаны все %d товаров';
        return $translation;
    }
    if ($single === 'Showing %1$d&ndash;%2$d of %3$d result' || $plural === 'Showing %1$d&ndash;%2$d of %3$d results') {
        if ($lang === 'uz') return '%1$d–%2$d / %3$d ta mahsulot';
        if ($lang === 'ru') return 'Показано %1$d–%2$d из %3$d';
        return $translation;
    }
    if ($single === 'Category:') {
        if ($lang === 'uz') return $number === 1 ? 'Kategoriya:' : 'Kategoriyalar:';
        if ($lang === 'ru') return $number === 1 ? 'Категория:' : 'Категории:';
        return $translation;
    }
    if ($single === 'Tag:') {
        if ($lang === 'uz') return $number === 1 ? 'Teg:' : 'Teglar:';
        if ($lang === 'ru') return $number === 1 ? 'Метка:' : 'Метки:';
        return $translation;
    }
    return $translation;
}

// Kategoriya nomlarini tarjima qilish
add_filter('get_term', 'jl_i18n_category_term', 15, 2);
function jl_i18n_category_term($term, $taxonomy) {
    if (is_admin() || $taxonomy !== 'product_cat' || !is_object($term) || empty($term->slug)) {
        return $term;
    }
    $key = 'cat_' . $term->slug;
    $translated = jl_t($key);
    if ($translated !== $key) {
        $term->name = $translated;
    }
    return $term;
}

// WooCommerce umumiy matnlarini tarjima qilish (Breadcrumb Home, Add to cart, Sort, Cart, Checkout)
add_filter('woocommerce_breadcrumb_defaults', function ($defaults) {
    $lang = jl_get_lang();
    if ($lang === 'uz') $defaults['home'] = 'Asosiy';
    elseif ($lang === 'ru') $defaults['home'] = 'Главная';
    else $defaults['home'] = 'Home';
    return $defaults;
});

if (jl_get_lang() !== 'en') {
    add_filter('woocommerce_catalog_orderby', function ($options) {
        $lang = jl_get_lang();
        if ($lang === 'uz') {
            return [
                'menu_order' => 'Standart tartib',
                'popularity' => 'Ommabopligi bo‘yicha',
                'date'       => 'Eng yangilari',
                'price'      => 'Narxi: arzondan qimmatga',
                'price-desc' => 'Narxi: qimmatdan arzonga',
            ];
        }
        if ($lang === 'ru') {
            return [
                'menu_order' => 'По умолчанию',
                'popularity' => 'По популярности',
                'date'       => 'Сначала новинки',
                'price'      => 'Цена: по возрастанию',
                'price-desc' => 'Цена: по убыванию',
            ];
        }
        return $options;
    });

    add_filter('gettext', 'jl_i18n_woocommerce_gettext', 20, 3);
}
function jl_i18n_woocommerce_gettext($translated, $text, $domain) {
    $lang = jl_get_lang();
    if ($lang === 'en' || is_admin()) {
        return $translated;
    }

    $map = [
        'uz' => [
            'Add to cart'                      => 'Savatga qo‘shish',
            'Showing all %d results'           => 'Barcha %d ta natija ko‘rsatilmoqda',
            'Showing the single result'        => '1 ta natija ko‘rsatilmoqda',
            'No products were found matching your selection.' => 'Ushbu bo‘limda hozircha mahsulotlar tez orada qo‘shiladi.',
            'Description'                      => 'Tavsif',
            'Additional information'           => 'Qo‘shimcha ma’lumot',
            'Related products'                 => 'O‘xshash taqinchoqlar',
            'Reviews (%d)'                     => 'Fikrlar (%d)',
            'There are no reviews yet.'        => 'Hozircha fikrlar mavjud emas.',
            'Be the first to review &ldquo;%s&rdquo;' => '“%s” haqida birinchi bo‘lib fikr bildiring',
            'Weight'                           => 'Og‘irligi',
            'Category:'                        => 'Kategoriya:',
            'SKU:'                             => 'Artikul:',
            'Proceed to checkout'              => 'Buyurtmani rasmiylashtirish',
            'Your cart is currently empty!'    => 'Savatchangiz hozircha bo‘sh!',
            'New in store'                     => 'Yangi taqinchoqlar',
            'Submit'                           => 'Yuborish',
            'Your rating'                      => 'Bahoyingiz',
            'Your review'                      => 'Fikringiz',
        ],
        'ru' => [
            'Add to cart'                      => 'В корзину',
            'Showing all %d results'           => 'Показаны все %d товаров',
            'Showing the single result'        => 'Найден 1 товар',
            'No products were found matching your selection.' => 'В данном разделе украшения скоро появятся.',
            'Description'                      => 'Описание',
            'Additional information'           => 'Дополнительная информация',
            'Related products'                 => 'Похожие украшения',
            'Reviews (%d)'                     => 'Отзывы (%d)',
            'There are no reviews yet.'        => 'Отзывов пока нет.',
            'Be the first to review &ldquo;%s&rdquo;' => 'Оставьте первый отзыв на «%s»',
            'Weight'                           => 'Вес',
            'Category:'                        => 'Категория:',
            'SKU:'                             => 'Артикул:',
            'Proceed to checkout'              => 'Оформить заказ',
            'Your cart is currently empty!'    => 'Ваша корзина пока пуста!',
            'New in store'                     => 'Новые поступления',
            'Submit'                           => 'Отправить',
            'Your rating'                      => 'Ваша оценка',
            'Your review'                      => 'Ваш отзыв',
        ],
    ];

    if (isset($map[$lang][$text])) {
        return $map[$lang][$text];
    }
    return $translated;
}
