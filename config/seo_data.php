<?php
/**
 * SEO seed data for programmatic landing pages (cities, states, cuisine types).
 * The city rows are inserted into `seo_cities` on first use (idempotent) so the
 * Super Admin can then edit them. Cuisine types are code-defined (small, stable).
 *
 * Each city carries real, distinct attributes (state, local specialty dishes,
 * a one-line hook) so the generated pages are genuinely unique, not thin doorways.
 */

/** @return array<int,array> city rows */
function seoCitySeed(): array {
    // [name, name_gu, state, slug, tier, lat, lng, [local foods], hook]
    $c = [
        ['Ahmedabad','અમદાવાદ','Gujarat','ahmedabad',1,23.0225,72.5714,['Dhokla','Fafda-Jalebi','Gujarati Thali'],'the bustling food capital of Gujarat, from Manek Chowk night stalls to heritage thali houses'],
        ['Surat','સુરત','Gujarat','surat',1,21.1702,72.8311,['Locho','Undhiyu','Ghari'],'famous for its street food energy — Locho, Khaman and late-night Ghari'],
        ['Vadodara','વડોદરા','Gujarat','vadodara',2,22.3072,73.1812,['Sev Usal','Lilva Kachori','Bhakharwadi'],'the cultural city where Sev Usal and Lilva Kachori rule the streets'],
        ['Rajkot','રાજકોટ','Gujarat','rajkot',2,22.3039,70.8022,['Chikki','Penda','Gathiya'],'the heart of Saurashtra, known for Penda, Chikki and hearty Kathiyawadi food'],
        ['Bhavnagar','ભાવનગર','Gujarat','bhavnagar',2,21.7645,72.1519,['Ganthiya','Fuljar Soda','Sev Mamra'],'a coastal Saurashtra city loved for Ganthiya and Fuljar soda'],
        ['Jamnagar','જામનગર','Gujarat','jamnagar',2,22.4707,70.0577,['Kachori','Ghughra','Bandhani Sweets'],'the brass city with a big appetite for Kachori and Ghughra'],
        ['Junagadh','જૂનાગઢ','Gujarat','junagadh',2,21.5222,70.4579,['Ghebar','Kesar Mango','Ganthiya'],'gateway to Girnar, famous for Kesar mangoes and traditional Ganthiya'],
        ['Gandhinagar','ગાંધીનગર','Gujarat','gandhinagar',2,23.2156,72.6369,['Gujarati Thali','Handvo','Muthiya'],'the green capital of Gujarat with a growing café and thali scene'],
        ['Anand','આણંદ','Gujarat','anand',3,22.5645,72.9289,['Basundi','Doodh Peda','Chaas'],'the milk capital of India — the home of Amul and rich Basundi'],
        ['Bharuch','ભરૂચ','Gujarat','bharuch',3,21.7051,72.9959,['Sing Bhajiya','Khaman','Sukhadi'],'an ancient port town known for Sing Bhajiya and Sukhadi'],
        ['Dwarka','દ્વારકા','Gujarat','dwarka',3,22.2394,68.9678,['Prasad Thali','Gota','Chai'],'the holy coastal town where pilgrims enjoy simple satvik thalis'],
        ['Porbandar','પોરબંદર','Gujarat','porbandar',3,21.6417,69.6293,['Khaja','Fish Curry','Ganthiya'],'birthplace of Gandhiji, a coastal town famous for Khaja sweets'],
        ['Morbi','મોરબી','Gujarat','morbi',3,22.8173,70.8370,['Chevdo','Penda','Fafda'],'the ceramic city of Saurashtra with a taste for Chevdo and Penda'],
        ['Mehsana','મહેસાણા','Gujarat','mehsana',3,23.5880,72.3693,['Doodhpak','Thabdi','Chaas'],'a dairy-rich North Gujarat town known for Thabdi peda'],
        ['Navsari','નવસારી','Gujarat','navsari',3,20.9467,72.9520,['Ponk','Surti Undhiyu','Nankhatai'],'a South Gujarat town famous for winter Ponk and Parsi bakes'],
        ['Valsad','વલસાડ','Gujarat','valsad',3,20.5992,72.9342,['Hafus Mango','Doodh Pak','Ponk'],'the Alphonso mango belt of South Gujarat'],
        ['Vapi','વાપી','Gujarat','vapi',3,20.3893,72.9106,['Locho','Vada Pav','Sev Khamani'],'an industrial hub on the Gujarat–Maharashtra border with mixed street food'],
        ['Bhuj','ભુજ','Gujarat','bhuj',3,23.2419,69.6669,['Dabeli','Kutchi Bhungra','Gulab Pak'],'the heart of Kutch, birthplace of the legendary Dabeli'],
        ['Gandhidham','ગાંધીધામ','Gujarat','gandhidham',3,23.0753,70.1337,['Dabeli','Pav Bhaji','Chai'],'a fast-growing Kutch port city with a strong Dabeli culture'],
        ['Palanpur','પાલનપુર','Gujarat','palanpur',3,24.1747,72.4381,['Mesub','Ghughra','Khaja'],'the diamond town of Banaskantha, known for Mesub sweets'],
        ['Patan','પાટણ','Gujarat','patan',3,23.8493,72.1266,['Patan Dhokli','Khichu','Chaas'],'a heritage town famous for Patola silk and homely Gujarati food'],
        ['Veraval','વેરાવળ','Gujarat','veraval',3,20.9159,70.3629,['Fish Curry','Ganthiya','Gota'],'a major fishing port near Somnath'],
        ['Amreli','અમરેલી','Gujarat','amreli',3,21.6032,71.2221,['Ponk','Sev Tameta','Penda'],'a Saurashtra town with rich Kathiyawadi flavours'],
        ['Surendranagar','સુરેન્દ્રનગર','Gujarat','surendranagar',3,22.7276,71.6370,['Sev Usal','Ganthiya','Chikki'],'a central Saurashtra town known for spicy Sev Usal'],
        ['Godhra','ગોધરા','Gujarat','godhra',3,22.7788,73.6143,['Kachori','Samosa','Jalebi'],'a Panchmahal town with lively snack markets'],
        ['Nadiad','નડિયાદ','Gujarat','nadiad',3,22.6939,72.8618,['Bhusu','Chavanu','Basundi'],'a Charotar town famous for Bhusu farsan'],
        ['Mumbai','मुंबई','Maharashtra','mumbai',1,19.0760,72.8777,['Vada Pav','Pav Bhaji','Bhel Puri'],'India\'s street-food megacity — Vada Pav, Pav Bhaji and everything in between'],
        ['Pune','पुणे','Maharashtra','pune',1,18.5204,73.8567,['Misal Pav','Bhakarwadi','Mastani'],'the cultural capital of Maharashtra, famous for spicy Misal Pav'],
        ['Delhi','दिल्ली','Delhi','delhi',1,28.6139,77.2090,['Chole Bhature','Parathe','Chaat'],'the national capital with legendary Chole Bhature and Old Delhi chaat'],
        ['Bengaluru','ಬೆಂಗಳೂರು','Karnataka','bengaluru',1,12.9716,77.5946,['Masala Dosa','Idli','Filter Coffee'],'India\'s tech capital, home of the crispy Masala Dosa and filter coffee'],
        ['Hyderabad','హైదరాబాద్','Telangana','hyderabad',1,17.3850,78.4867,['Biryani','Haleem','Irani Chai'],'the city of Nizami Biryani, Haleem and Irani chai'],
        ['Chennai','சென்னை','Tamil Nadu','chennai',1,13.0827,80.2707,['Idli','Dosa','Filter Coffee'],'the heart of South Indian tiffin culture'],
        ['Kolkata','কলকাতা','West Bengal','kolkata',1,22.5726,88.3639,['Kathi Roll','Mishti','Puchka'],'the city of joy, famous for Kathi rolls and Mishti'],
        ['Jaipur','जयपुर','Rajasthan','jaipur',1,26.9124,75.7873,['Dal Baati','Pyaaz Kachori','Ghewar'],'the Pink City, home of Dal Baati Churma and Pyaaz Kachori'],
        ['Lucknow','लखनऊ','Uttar Pradesh','lucknow',1,26.8467,80.9462,['Tunday Kebab','Biryani','Kulfi'],'the city of Nawabi Awadhi cuisine and melt-in-mouth kebabs'],
        ['Indore','इंदौर','Madhya Pradesh','indore',1,22.7196,75.8577,['Poha-Jalebi','Bhutte Ka Kees','Sarafa'],'India\'s cleanest city and its most legendary street-food hub'],
        ['Nagpur','नागपूर','Maharashtra','nagpur',2,21.1458,79.0882,['Saoji','Tarri Poha','Orange Barfi'],'the orange city, famous for fiery Saoji cuisine'],
        ['Bhopal','भोपाल','Madhya Pradesh','bhopal',2,23.2599,77.4126,['Poha','Bhopali Gosht','Jalebi'],'the city of lakes with a rich Nawabi and Poha culture'],
        ['Kanpur','कानपुर','Uttar Pradesh','kanpur',2,26.4499,80.3319,['Thaggu Ke Laddu','Chaat','Kulfi'],'an industrial UP city with famous laddus and chaat'],
        ['Nashik','नाशिक','Maharashtra','nashik',2,19.9975,73.7898,['Misal','Chivda','Grapes'],'the wine capital of India, also loved for spicy Misal'],
        ['Agra','आगरा','Uttar Pradesh','agra',2,27.1767,78.0081,['Petha','Bedai','Dalmoth'],'home of the Taj Mahal and the world-famous Agra Petha'],
        ['Kochi','കൊച്ചി','Kerala','kochi',2,9.9312,76.2673,['Appam','Fish Molee','Puttu'],'the queen of the Arabian Sea, famous for seafood and Appam'],
        ['Chandigarh','ਚੰਡੀਗੜ੍ਹ','Chandigarh','chandigarh',2,30.7333,76.7794,['Chole Bhature','Butter Chicken','Lassi'],'the well-planned city with hearty Punjabi food'],
        ['Coimbatore','கோயம்புத்தூர்','Tamil Nadu','coimbatore',2,11.0168,76.9558,['Dosa','Kongu Chicken','Filter Coffee'],'the Manchester of South India with rich Kongunadu cuisine'],
        ['Visakhapatnam','విశాఖపట్నం','Andhra Pradesh','visakhapatnam',2,17.6868,83.2185,['Andhra Meals','Bongulo Chicken','Bobbatlu'],'a coastal city known for spicy Andhra seafood'],
        ['Ludhiana','ਲੁਧਿਆਣਾ','Punjab','ludhiana',2,30.9010,75.8573,['Sarson Da Saag','Makki Roti','Lassi'],'the industrial hub of Punjab with classic Punjabi dhaba food'],
        // ---- Added in seed v2 (more Gujarat towns + major cities across India) ----
        ['Khambhat','ખંભાત','Gujarat','khambhat',3,22.3181,72.6190,['Halwasan','Sutarfeni','Papad Chavanu'],'the old port town of Cambay, famous across Gujarat for Halwasan and Sutarfeni'],
        ['Dakor','ડાકોર','Gujarat','dakor',3,22.7531,73.1497,['Dakor na Gota','Magas','Chaas'],'the Ranchhodraiji temple town whose Gota every pilgrim stops for'],
        ['Mandvi','માંડવી','Gujarat','mandvi',3,22.8327,69.3520,['Dabeli','Kutchi Pakwan','Mesub'],'the Kutch beach town known as the home of the original Dabeli'],
        ['Gondal','ગોંડલ','Gujarat','gondal',3,21.9612,70.7921,['Gondal Bhajiya','Penda','Kathiyawadi Thali'],'a princely Saurashtra town known for its spicy chillies and bhajiya'],
        ['Deesa','ડીસા','Gujarat','deesa',3,24.2585,72.1907,['Batata Vada','Kachori','Chaas'],'the potato capital of North Gujarat with a busy highway food scene'],
        ['Himmatnagar','હિંમતનગર','Gujarat','himmatnagar',3,23.5969,72.9630,['Dal Bati','Gujarati Thali','Lassi'],'the Sabarkantha hub on the Ahmedabad–Udaipur highway, full of dhabas and thali houses'],
        ['Ankleshwar','અંકલેશ્વર','Gujarat','ankleshwar',3,21.6264,73.0152,['Sing Bhajiya','Khaman','Punjabi Thali'],'an industrial town by the Narmada with a large working lunch and dinner crowd'],
        ['Bardoli','બારડોલી','Gujarat','bardoli',3,21.1255,73.1122,['Patra','Khichu','Surti Undhiyu'],'the historic South Gujarat town famous for Bardoli patra'],
        ['Dahod','દાહોદ','Gujarat','dahod',3,22.8370,74.2533,['Kachori','Ratlami Sev','Dal Paniya'],'the eastern gateway of Gujarat where Gujarati and Malwa flavours meet'],
        ['Palitana','પાલીતાણા','Gujarat','palitana',3,21.5257,71.8234,['Jain Thali','Khakhra','Gulkand'],'the Jain pilgrimage town of Shatrunjaya, known for pure vegetarian Jain food'],
        ['Ambaji','અંબાજી','Gujarat','ambaji',3,24.3310,72.8500,['Mohanthal Prasad','Dal Bati','Gujarati Thali'],'the Shaktipeeth town where lakhs of pilgrims eat every Poonam'],
        ['Botad','બોટાદ','Gujarat','botad',3,22.1700,71.6660,['Ganthiya','Penda','Kathiyawadi Thali'],'a Saurashtra market town with a love for fresh Ganthiya'],
        ['Thane','ઠાણે','Maharashtra','thane',1,19.2183,72.9781,['Misal Pav','Vada Pav','Thalipeeth'],'the city of lakes next to Mumbai, famous for fiery Mamledar Misal'],
        ['Navi Mumbai','નવી મુંબઈ','Maharashtra','navi-mumbai',1,19.0330,73.0297,['Vada Pav','Pav Bhaji','Seafood Thali'],'the planned twin city of Mumbai with fast-growing café and food-court culture'],
        ['Aurangabad','ઔરંગાબાદ','Maharashtra','aurangabad',2,19.8762,75.3433,['Naan Qalia','Tahri','Imarti'],'the gateway to Ajanta–Ellora, known for Mughlai Naan Qalia'],
        ['Kolhapur','કોલ્હાપુર','Maharashtra','kolhapur',2,16.7050,74.2433,['Kolhapuri Misal','Tambda Rassa','Pandhra Rassa'],'the city of bold flavours — Kolhapuri Misal and Tambda–Pandhra Rassa'],
        ['Panaji','પણજી','Goa','panaji',2,15.4909,73.8278,['Fish Curry Rice','Bebinca','Chicken Cafreal'],'the relaxed capital of Goa, full of beach shacks, cafés and Goan–Portuguese kitchens'],
        ['Mysuru','મૈસૂર','Karnataka','mysuru',2,12.2958,76.6394,['Mysore Pak','Mysore Masala Dosa','Filter Coffee'],'the palace city that gave India Mysore Pak and the Mysore masala dosa'],
        ['Mangaluru','મેંગલુરુ','Karnataka','mangaluru',2,12.9141,74.8560,['Neer Dosa','Chicken Ghee Roast','Goli Baje'],'the coastal Karnataka city loved for Ghee Roast and Neer Dosa'],
        ['Madurai','મદુરાઈ','Tamil Nadu','madurai',2,9.9252,78.1198,['Jigarthanda','Kari Dosa','Parotta'],'the temple city that never sleeps, home of Jigarthanda and late-night parotta stalls'],
        ['Thiruvananthapuram','તિરુવનંતપુરમ','Kerala','thiruvananthapuram',2,8.5241,76.9366,['Kerala Sadya','Kappa and Fish Curry','Payasam'],'the capital of Kerala, known for traditional Sadya and coastal seafood'],
        ['Kozhikode','કોઝિકોડ','Kerala','kozhikode',2,11.2588,75.7804,['Kozhikode Biryani','Kozhikodan Halwa','Banana Chips'],'the Malabar food capital, famous for its biryani and Halwa street'],
        ['Vijayawada','વિજયવાડા','Andhra Pradesh','vijayawada',2,16.5062,80.6480,['Andhra Meals','Punugulu','Pulihora'],'the busy Krishna-river city with a big appetite for spicy Andhra meals'],
        ['Guntur','ગુંટુર','Andhra Pradesh','guntur',2,16.3067,80.4365,['Mirchi Bajji','Gongura Pachadi','Guntur Chicken'],'the chilli capital of India, where the food is proudly spicy'],
        ['Bhubaneswar','ભુવનેશ્વર','Odisha','bhubaneswar',2,20.2961,85.8245,['Dalma','Chhena Poda','Pakhala'],'the temple city of Odisha with a growing café culture and classic Odia thalis'],
        ['Cuttack','કટક','Odisha','cuttack',2,20.4625,85.8830,['Dahibara Aloo Dum','Chaat','Rasabali'],'the silver city famous for its Dahibara Aloo Dum street food'],
        ['Patna','પટના','Bihar','patna',1,25.5941,85.1376,['Litti Chokha','Sattu Paratha','Khaja'],'the capital of Bihar, where Litti Chokha is served on every corner'],
        ['Ranchi','રાંચી','Jharkhand','ranchi',2,23.3441,85.3096,['Dhuska','Litti Chokha','Thekua'],'the city of waterfalls, known for Dhuska and tribal-inspired Jharkhandi food'],
        ['Guwahati','ગુવાહાટી','Assam','guwahati',2,26.1445,91.7362,['Assamese Thali','Masor Tenga','Pitha'],'the gateway to the North-East, serving Assamese thalis and Assam tea'],
        ['Raipur','રાયપુર','Chhattisgarh','raipur',2,21.2514,81.6296,['Chila','Fara','Poha'],'the capital of Chhattisgarh with its own rice-based snacks like Chila and Fara'],
        ['Dehradun','દેહરાદૂન','Uttarakhand','dehradun',2,30.3165,78.0322,['Momos','Bun Tikki','Bakery Rusk'],'the valley city of schools and old bakeries, with a strong café culture'],
        ['Haridwar','હરિદ્વાર','Uttarakhand','haridwar',2,29.9457,78.1642,['Aloo Puri','Kachori','Lassi'],'the holy Ganga city where pure-vegetarian Aloo Puri and Kachori feed lakhs of pilgrims'],
        ['Rishikesh','ઋષિકેશ','Uttarakhand','rishikesh',3,30.0869,78.2676,['Chole Bhature','Vegetarian Thali','Masala Chai'],'the yoga capital of the world, lined with riverside vegetarian cafés'],
        ['Varanasi','વારાણસી','Uttar Pradesh','varanasi',1,25.3176,82.9739,['Kachori Sabzi','Tamatar Chaat','Banarasi Lassi'],'the timeless city of ghats, famous for its chaat, lassi and Banarasi paan'],
        ['Prayagraj','પ્રયાગરાજ','Uttar Pradesh','prayagraj',2,25.4358,81.8463,['Kachori Sabzi','Chaat','Dahi Jalebi'],'the Sangam city with a rich street-food tradition in Loknath lane'],
        ['Meerut','મેરઠ','Uttar Pradesh','meerut',2,28.9845,77.7064,['Revdi','Gajak','Nan Khatai'],'the western UP city known for Revdi, Gajak and Nan Khatai'],
        ['Noida','નોઈડા','Uttar Pradesh','noida',1,28.5355,77.3910,['Chole Bhature','Momos','Biryani'],'the IT and office hub of NCR, packed with food courts, cafés and cloud kitchens'],
        ['Ghaziabad','ગાઝિયાબાદ','Uttar Pradesh','ghaziabad',1,28.6692,77.4538,['Chole Bhature','Chaat','Kebabs'],'a fast-growing NCR city with busy markets and family restaurants'],
        ['Gurugram','ગુરુગ્રામ','Haryana','gurugram',1,28.4595,77.0266,['Butter Chicken','Momos','Craft Burgers'],'the corporate capital of NCR, known for its restaurants, breweries and cyber-hub food streets'],
        ['Faridabad','ફરીદાબાદ','Haryana','faridabad',1,28.4089,77.3178,['Chole Kulche','Parathas','Chaat'],'the industrial NCR city with a strong dhaba and street-food culture'],
        ['Amritsar','અમૃતસર','Punjab','amritsar',1,31.6340,74.8723,['Amritsari Kulcha','Chole','Lassi'],'the city of the Golden Temple and the best Kulcha–Lassi in India'],
        ['Jalandhar','જલંધર','Punjab','jalandhar',2,31.3260,75.5762,['Chole Bhature','Butter Chicken','Lassi'],'the sports city of Punjab with famous dhabas on the GT Road'],
        ['Patiala','પટિયાલા','Punjab','patiala',2,30.3398,76.3869,['Patiala Lassi','Chole Bhature','Tandoori Chicken'],'the royal city known for generous Punjabi portions and tall glasses of lassi'],
        ['Jodhpur','જોધપુર','Rajasthan','jodhpur',2,26.2389,73.0243,['Mirchi Vada','Mawa Kachori','Makhaniya Lassi'],'the blue city, home of Mirchi Vada and Mawa Kachori'],
        ['Udaipur','ઉદયપુર','Rajasthan','udaipur',2,24.5854,73.7125,['Dal Baati Churma','Mirchi Bada','Gatte ki Sabzi'],'the city of lakes, full of rooftop restaurants serving Mewari food'],
        ['Kota','કોટા','Rajasthan','kota',2,25.2138,75.8648,['Kota Kachori','Poha','Chai'],'the coaching capital of India, where lakhs of students live on Kachori and mess thalis'],
        ['Ajmer','અજમેર','Rajasthan','ajmer',2,26.4499,74.6399,['Kadhi Kachori','Sohan Halwa','Biryani'],'the Dargah city known for Kadhi Kachori and Sohan Halwa'],
        ['Bikaner','બીકાનેર','Rajasthan','bikaner',2,28.0229,73.3119,['Bikaneri Bhujia','Rasgulla','Raj Kachori'],'the desert city that gave India Bikaneri Bhujia'],
        ['Gwalior','ગ્વાલિયર','Madhya Pradesh','gwalior',2,26.2183,78.1828,['Bedai','Gajak','Poha Jalebi'],'the fort city of Madhya Pradesh, loved for its morning Bedai and winter Gajak'],
        ['Jabalpur','જબલપુર','Madhya Pradesh','jabalpur',2,23.1815,79.9864,['Khoye ki Jalebi','Poha','Aloo Bonda'],'the marble-rocks city famous for its unique Khoye ki Jalebi'],
        ['Ujjain','ઉજ્જૈન','Madhya Pradesh','ujjain',2,23.1765,75.7885,['Dal Bafla','Poha','Sabudana Khichdi'],'the Mahakal city where pilgrims start the day with Poha and end with Dal Bafla'],
        ['Srinagar','શ્રીનગર','Jammu and Kashmir','srinagar',2,34.0837,74.7973,['Rogan Josh','Wazwan','Kahwa'],'the summer capital of Kashmir, famous for Wazwan feasts and Kahwa'],
        ['Jammu','જમ્મુ','Jammu and Kashmir','jammu',2,32.7266,74.8570,['Rajma Chawal','Kaladi Kulcha','Kachalu Chaat'],'the city of temples, known for Rajma Chawal and Kaladi Kulcha'],
        ['Shimla','શિમલા','Himachal Pradesh','shimla',2,31.1048,77.1734,['Siddu','Chana Madra','Babru'],'the queen of hill stations, with Mall Road cafés and Himachali Siddu'],
        ['Siliguri','સિલીગુડી','West Bengal','siliguri',2,26.7271,88.3953,['Momos','Thukpa','Darjeeling Tea'],'the gateway to Darjeeling and Sikkim, loved for Momos and Thukpa'],
    ];
    if (function_exists('seoExtraCities')) { $c = array_merge($c, seoExtraCities()); }   // v1.22 nearby Saurashtra towns
    $rows = [];
    foreach ($c as $x) {
        $rows[] = [
            'city_name' => $x[0], 'city_name_gu' => $x[1], 'state' => $x[2], 'slug' => $x[3],
            'population_tier' => $x[4], 'latitude' => $x[5], 'longitude' => $x[6],
            'foods' => $x[7], 'hook' => $x[8],
        ];
    }
    return $rows;
}

/** Cuisine / business-type pages: /qr-menu-for/{slug}. */
function seoCuisineTypes(): array {
    return [
        'cafe'          => ['Café', 'Cafés', '☕', 'Give your café a sleek QR menu customers scan at the table — perfect for coffee, snacks and quick bites.'],
        'dhaba'         => ['Dhaba', 'Dhabas', '🍛', 'A simple, fast QR menu for highway dhabas — no printing, instant updates, works on any phone.'],
        'bakery'        => ['Bakery', 'Bakeries', '🥐', 'Show off cakes, breads and pastries with a photo-rich digital menu and easy online ordering.'],
        'cloud-kitchen' => ['Cloud Kitchen', 'Cloud Kitchens', '🍱', 'Run a delivery-first menu with WhatsApp ordering and zero commission per order.'],
        'food-truck'    => ['Food Truck', 'Food Trucks', '🚚', 'A scannable QR menu that follows your truck anywhere — update items and prices on the go.'],
        'fine-dining'   => ['Fine Dining Restaurant', 'Fine Dining Restaurants', '🍷', 'An elegant, branded digital menu with rich descriptions and a premium look.'],
        'sweet-shop'    => ['Sweet Shop', 'Sweet Shops', '🍬', 'Display mithai by weight and piece with clear prices — ideal for festivals and gifting.'],
        'juice-bar'     => ['Juice Bar', 'Juice Bars', '🥤', 'A colourful QR menu for juices, shakes and smoothies with quick counter ordering.'],
    ] + (function_exists('seoExtraTypes') ? seoExtraTypes() : []);   // v1.22 more business types
}
