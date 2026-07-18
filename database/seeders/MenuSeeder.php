<?php

namespace Database\Seeders;

use App\Enums\Station;
use App\Models\ItemAddon;
use App\Models\ItemVariant;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use Illuminate\Database\Seeder;

class MenuSeeder extends Seeder
{
    /**
     * A realistic Indian menu for the demo restaurant. Some items carry a `hi`
     * translation and some do not — the missing ones exercise the i18n fallback
     * to the restaurant's default locale.
     */
    public function run(): void
    {
        $restaurant = Restaurant::where('slug', 'dinesync-demo')->first();

        if (! $restaurant) {
            return;
        }

        $menu = [
            [
                'name' => ['en' => 'Starters', 'hi' => 'स्टार्टर'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Paneer Tikka', 'hi' => 'पनीर टिक्का'], 'price' => 260, 'veg' => true, 'variants' => ['Half' => 0, 'Full' => 120]],
                    ['name' => ['en' => 'Hara Bhara Kebab', 'hi' => 'हरा भरा कबाब'], 'price' => 220, 'veg' => true],
                    ['name' => ['en' => 'Veg Spring Roll', 'hi' => 'वेज स्प्रिंग रोल'], 'price' => 180, 'veg' => true],
                    ['name' => ['en' => 'Crispy Corn', 'hi' => 'क्रिस्पी कॉर्न'], 'price' => 210, 'veg' => true],
                    ['name' => ['en' => 'Mushroom Tikka'], 'price' => 250, 'veg' => true],
                    ['name' => ['en' => 'Chicken 65'], 'price' => 290, 'veg' => false],
                    ['name' => ['en' => 'Chicken Tikka', 'hi' => 'चिकन टिक्का'], 'price' => 310, 'veg' => false, 'variants' => ['Half' => 0, 'Full' => 130]],
                    ['name' => ['en' => 'Tandoori Chicken', 'hi' => 'तंदूरी चिकन'], 'price' => 380, 'veg' => false, 'variants' => ['Half' => 0, 'Full' => 220]],
                    ['name' => ['en' => 'Tandoori Wings'], 'price' => 320, 'veg' => false, 'addons' => ['Extra spicy' => 0, 'Mint chutney' => 20]],
                    ['name' => ['en' => 'Fish Amritsari', 'hi' => 'फिश अमृतसरी'], 'price' => 360, 'veg' => false],
                    ['name' => ['en' => 'Seekh Kebab', 'hi' => 'सीख कबाब'], 'price' => 330, 'veg' => false, 'addons' => ['Rumali Roti' => 30]],
                ],
            ],
            [
                'name' => ['en' => 'Chaat & Street Food', 'hi' => 'चाट और स्ट्रीट फूड'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Gol Gappe', 'hi' => 'गोल गप्पे'], 'price' => 60, 'veg' => true, 'variants' => ['6 Pcs' => 0, '12 Pcs' => 50]],
                    ['name' => ['en' => 'Papdi Chaat', 'hi' => 'पापड़ी चाट'], 'price' => 90, 'veg' => true],
                    ['name' => ['en' => 'Dahi Bhalla', 'hi' => 'दही भल्ला'], 'price' => 100, 'veg' => true],
                    ['name' => ['en' => 'Aloo Tikki Chaat', 'hi' => 'आलू टिक्की चाट'], 'price' => 80, 'veg' => true],
                    ['name' => ['en' => 'Bhalla Papdi', 'hi' => 'भल्ला पापड़ी'], 'price' => 110, 'veg' => true],
                    ['name' => ['en' => 'Raj Kachori', 'hi' => 'राज कचौरी'], 'price' => 130, 'veg' => true],
                    ['name' => ['en' => 'Samosa Chaat', 'hi' => 'समोसा चाट'], 'price' => 90, 'veg' => true],
                    ['name' => ['en' => 'Chole Bhature', 'hi' => 'छोले भटूरे'], 'price' => 150, 'veg' => true, 'addons' => ['Extra Bhatura' => 40, 'Extra Chole' => 50]],
                    ['name' => ['en' => 'Pav Bhaji', 'hi' => 'पाव भाजी'], 'price' => 140, 'veg' => true, 'addons' => ['Extra Pav' => 20, 'Extra Butter' => 15]],
                ],
            ],
            [
                'name' => ['en' => 'Main Course', 'hi' => 'मुख्य पकवान'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Butter Chicken', 'hi' => 'बटर चिकन'], 'price' => 380, 'veg' => false, 'variants' => ['Half' => 0, 'Full' => 160], 'addons' => ['Extra gravy' => 40]],
                    ['name' => ['en' => 'Kadhai Chicken', 'hi' => 'कढ़ाई चिकन'], 'price' => 360, 'veg' => false, 'variants' => ['Half' => 0, 'Full' => 150]],
                    ['name' => ['en' => 'Chicken Curry', 'hi' => 'चिकन करी'], 'price' => 320, 'veg' => false],
                    ['name' => ['en' => 'Mutton Rogan Josh', 'hi' => 'मटन रोगन जोश'], 'price' => 480, 'veg' => false],
                    ['name' => ['en' => 'Egg Curry', 'hi' => 'अंडा करी'], 'price' => 220, 'veg' => false],
                    ['name' => ['en' => 'Paneer Butter Masala', 'hi' => 'पनीर बटर मसाला'], 'price' => 340, 'veg' => true, 'addons' => ['Extra gravy' => 40]],
                    ['name' => ['en' => 'Shahi Paneer', 'hi' => 'शाही पनीर'], 'price' => 330, 'veg' => true],
                    ['name' => ['en' => 'Kadai Paneer', 'hi' => 'कढ़ाई पनीर'], 'price' => 330, 'veg' => true],
                    ['name' => ['en' => 'Palak Paneer', 'hi' => 'पालक पनीर'], 'price' => 310, 'veg' => true],
                    ['name' => ['en' => 'Dal Makhani', 'hi' => 'दाल मखनी'], 'price' => 260, 'veg' => true],
                    ['name' => ['en' => 'Dal Tadka', 'hi' => 'दाल तड़का'], 'price' => 220, 'veg' => true],
                    ['name' => ['en' => 'Kadai Mushroom'], 'price' => 300, 'veg' => true],
                    ['name' => ['en' => 'Mix Veg', 'hi' => 'मिक्स वेज'], 'price' => 250, 'veg' => true],
                    ['name' => ['en' => 'Malai Kofta', 'hi' => 'मलाई कोफ्ता'], 'price' => 320, 'veg' => true],
                    ['name' => ['en' => 'Chole Masala', 'hi' => 'छोले मसाला'], 'price' => 230, 'veg' => true],
                ],
            ],
            [
                'name' => ['en' => 'Breads', 'hi' => 'रोटी'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Tandoori Roti', 'hi' => 'तंदूरी रोटी'], 'price' => 40, 'veg' => true, 'addons' => ['Butter' => 10]],
                    ['name' => ['en' => 'Butter Naan', 'hi' => 'बटर नान'], 'price' => 60, 'veg' => true],
                    ['name' => ['en' => 'Garlic Naan', 'hi' => 'गार्लिक नान'], 'price' => 80, 'veg' => true],
                    ['name' => ['en' => 'Cheese Naan', 'hi' => 'चीज़ नान'], 'price' => 100, 'veg' => true],
                    ['name' => ['en' => 'Laccha Paratha', 'hi' => 'लच्छा पराठा'], 'price' => 70, 'veg' => true],
                    ['name' => ['en' => 'Aloo Paratha', 'hi' => 'आलू पराठा'], 'price' => 90, 'veg' => true, 'addons' => ['Curd' => 30, 'Butter' => 15]],
                    ['name' => ['en' => 'Missi Roti', 'hi' => 'मिस्सी रोटी'], 'price' => 55, 'veg' => true],
                    ['name' => ['en' => 'Stuffed Kulcha', 'hi' => 'भरवां कुलचा'], 'price' => 95, 'veg' => true],
                ],
            ],
            [
                'name' => ['en' => 'Rice & Biryani', 'hi' => 'चावल और बिरयानी'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Chicken Biryani', 'hi' => 'चिकन बिरयानी'], 'price' => 320, 'veg' => false, 'variants' => ['Half' => 0, 'Full' => 140], 'addons' => ['Raita' => 30, 'Extra egg' => 25]],
                    ['name' => ['en' => 'Mutton Biryani', 'hi' => 'मटन बिरयानी'], 'price' => 420, 'veg' => false, 'variants' => ['Half' => 0, 'Full' => 180], 'addons' => ['Raita' => 30]],
                    ['name' => ['en' => 'Egg Biryani', 'hi' => 'अंडा बिरयानी'], 'price' => 240, 'veg' => false, 'addons' => ['Raita' => 30]],
                    ['name' => ['en' => 'Veg Biryani', 'hi' => 'वेज बिरयानी'], 'price' => 260, 'veg' => true, 'variants' => ['Half' => 0, 'Full' => 110], 'addons' => ['Raita' => 30]],
                    ['name' => ['en' => 'Paneer Biryani', 'hi' => 'पनीर बिरयानी'], 'price' => 290, 'veg' => true, 'addons' => ['Raita' => 30]],
                    ['name' => ['en' => 'Jeera Rice', 'hi' => 'जीरा राइस'], 'price' => 150, 'veg' => true],
                    ['name' => ['en' => 'Steamed Rice', 'hi' => 'सादा चावल'], 'price' => 120, 'veg' => true],
                    ['name' => ['en' => 'Curd Rice', 'hi' => 'दही चावल'], 'price' => 160, 'veg' => true],
                ],
            ],
            [
                'name' => ['en' => 'South Indian', 'hi' => 'साउथ इंडियन'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Plain Dosa', 'hi' => 'सादा डोसा'], 'price' => 110, 'veg' => true],
                    ['name' => ['en' => 'Masala Dosa', 'hi' => 'मसाला डोसा'], 'price' => 140, 'veg' => true, 'addons' => ['Extra Sambar' => 30, 'Extra Chutney' => 20]],
                    ['name' => ['en' => 'Paneer Dosa', 'hi' => 'पनीर डोसा'], 'price' => 180, 'veg' => true],
                    ['name' => ['en' => 'Mysore Masala Dosa', 'hi' => 'मैसूर मसाला डोसा'], 'price' => 170, 'veg' => true],
                    ['name' => ['en' => 'Cheese Dosa', 'hi' => 'चीज़ डोसा'], 'price' => 190, 'veg' => true],
                    ['name' => ['en' => 'Rava Dosa', 'hi' => 'रवा डोसा'], 'price' => 150, 'veg' => true],
                    ['name' => ['en' => 'Idli Sambar', 'hi' => 'इडली सांभर'], 'price' => 90, 'veg' => true, 'variants' => ['2 Pcs' => 0, '4 Pcs' => 70]],
                    ['name' => ['en' => 'Medu Vada', 'hi' => 'मेदु वड़ा'], 'price' => 100, 'veg' => true, 'variants' => ['2 Pcs' => 0, '4 Pcs' => 80]],
                    ['name' => ['en' => 'Onion Uttapam', 'hi' => 'प्याज़ उत्तपम'], 'price' => 140, 'veg' => true],
                    ['name' => ['en' => 'Mix Veg Uttapam', 'hi' => 'मिक्स वेज उत्तपम'], 'price' => 160, 'veg' => true],
                    ['name' => ['en' => 'Upma', 'hi' => 'उपमा'], 'price' => 90, 'veg' => true],
                ],
            ],
            [
                'name' => ['en' => 'Chinese', 'hi' => 'चाइनीज़'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Veg Manchurian', 'hi' => 'वेज मंचूरियन'], 'price' => 220, 'veg' => true, 'variants' => ['Dry' => 0, 'Gravy' => 20]],
                    ['name' => ['en' => 'Chilli Paneer', 'hi' => 'चिली पनीर'], 'price' => 260, 'veg' => true, 'variants' => ['Dry' => 0, 'Gravy' => 20]],
                    ['name' => ['en' => 'Chilli Chicken', 'hi' => 'चिली चिकन'], 'price' => 290, 'veg' => false, 'variants' => ['Dry' => 0, 'Gravy' => 20]],
                    ['name' => ['en' => 'Chicken Manchurian', 'hi' => 'चिकन मंचूरियन'], 'price' => 280, 'veg' => false],
                    ['name' => ['en' => 'Honey Chilli Potato', 'hi' => 'हनी चिली पोटैटो'], 'price' => 190, 'veg' => true],
                    ['name' => ['en' => 'Veg Hakka Noodles', 'hi' => 'वेज हक्का नूडल्स'], 'price' => 180, 'veg' => true],
                    ['name' => ['en' => 'Chicken Hakka Noodles', 'hi' => 'चिकन हक्का नूडल्स'], 'price' => 220, 'veg' => false],
                    ['name' => ['en' => 'Schezwan Noodles', 'hi' => 'शेज़वान नूडल्स'], 'price' => 200, 'veg' => true, 'addons' => ['Add Chicken' => 50, 'Add Egg' => 25]],
                    ['name' => ['en' => 'Veg Fried Rice', 'hi' => 'वेज फ्राइड राइस'], 'price' => 180, 'veg' => true],
                    ['name' => ['en' => 'Egg Fried Rice', 'hi' => 'एग फ्राइड राइस'], 'price' => 200, 'veg' => false],
                    ['name' => ['en' => 'Chicken Fried Rice', 'hi' => 'चिकन फ्राइड राइस'], 'price' => 230, 'veg' => false],
                    ['name' => ['en' => 'Veg Momos', 'hi' => 'वेज मोमोज'], 'price' => 120, 'veg' => true, 'variants' => ['Steamed' => 0, 'Fried' => 30, 'Tandoori' => 60], 'addons' => ['Extra Mayo' => 20, 'Spicy Chutney' => 10]],
                    ['name' => ['en' => 'Chicken Momos', 'hi' => 'चिकन मोमोज'], 'price' => 150, 'veg' => false, 'variants' => ['Steamed' => 0, 'Fried' => 30, 'Tandoori' => 60], 'addons' => ['Extra Mayo' => 20]],
                    ['name' => ['en' => 'Spring Roll Chicken'], 'price' => 210, 'veg' => false],
                    ['name' => ['en' => 'Manchow Soup', 'hi' => 'मनचाओ सूप'], 'price' => 130, 'veg' => true, 'addons' => ['Add Chicken' => 40]],
                    ['name' => ['en' => 'Hot & Sour Soup', 'hi' => 'हॉट एंड सॉर सूप'], 'price' => 130, 'veg' => true, 'addons' => ['Add Chicken' => 40]],
                ],
            ],
            [
                'name' => ['en' => 'Pizza', 'hi' => 'पिज़्ज़ा'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Margherita Pizza', 'hi' => 'मार्गेरिटा पिज़्ज़ा'], 'price' => 220, 'veg' => true, 'variants' => ['Regular' => 0, 'Medium' => 120, 'Large' => 240], 'addons' => ['Extra Cheese' => 60, 'Cheese Burst' => 90]],
                    ['name' => ['en' => 'Farmhouse Pizza', 'hi' => 'फार्महाउस पिज़्ज़ा'], 'price' => 300, 'veg' => true, 'variants' => ['Regular' => 0, 'Medium' => 140, 'Large' => 280], 'addons' => ['Extra Cheese' => 60]],
                    ['name' => ['en' => 'Paneer Tikka Pizza', 'hi' => 'पनीर टिक्का पिज़्ज़ा'], 'price' => 320, 'veg' => true, 'variants' => ['Regular' => 0, 'Medium' => 150, 'Large' => 290], 'addons' => ['Extra Cheese' => 60]],
                    ['name' => ['en' => 'Veggie Supreme Pizza'], 'price' => 340, 'veg' => true, 'variants' => ['Regular' => 0, 'Medium' => 150, 'Large' => 300]],
                    ['name' => ['en' => 'Corn & Cheese Pizza', 'hi' => 'कॉर्न चीज़ पिज़्ज़ा'], 'price' => 260, 'veg' => true, 'variants' => ['Regular' => 0, 'Medium' => 130, 'Large' => 250]],
                    ['name' => ['en' => 'Chicken Tikka Pizza', 'hi' => 'चिकन टिक्का पिज़्ज़ा'], 'price' => 360, 'veg' => false, 'variants' => ['Regular' => 0, 'Medium' => 160, 'Large' => 310], 'addons' => ['Extra Cheese' => 60, 'Extra Chicken' => 80]],
                    ['name' => ['en' => 'BBQ Chicken Pizza'], 'price' => 380, 'veg' => false, 'variants' => ['Regular' => 0, 'Medium' => 160, 'Large' => 320]],
                    ['name' => ['en' => 'Garlic Bread', 'hi' => 'गार्लिक ब्रेड'], 'price' => 140, 'veg' => true, 'addons' => ['Cheese Dip' => 40, 'Stuffed Cheese' => 60]],
                ],
            ],
            [
                'name' => ['en' => 'Rolls & Wraps', 'hi' => 'रोल और रैप'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Paneer Kathi Roll', 'hi' => 'पनीर काठी रोल'], 'price' => 150, 'veg' => true, 'addons' => ['Extra Paneer' => 50, 'Cheese' => 30]],
                    ['name' => ['en' => 'Chicken Kathi Roll', 'hi' => 'चिकन काठी रोल'], 'price' => 180, 'veg' => false, 'variants' => ['Single Egg' => 0, 'Double Egg' => 25], 'addons' => ['Extra Chicken' => 60]],
                    ['name' => ['en' => 'Egg Roll', 'hi' => 'अंडा रोल'], 'price' => 110, 'veg' => false, 'variants' => ['Single' => 0, 'Double' => 25]],
                    ['name' => ['en' => 'Veg Wrap', 'hi' => 'वेज रैप'], 'price' => 120, 'veg' => true],
                    ['name' => ['en' => 'Chicken Shawarma', 'hi' => 'चिकन शावरमा'], 'price' => 160, 'veg' => false, 'variants' => ['Roll' => 0, 'Plate' => 60], 'addons' => ['Extra Mayo' => 15]],
                ],
            ],
            [
                'name' => ['en' => 'Burgers & Snacks', 'hi' => 'बर्गर और स्नैक्स'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Aloo Tikki Burger', 'hi' => 'आलू टिक्की बर्गर'], 'price' => 90, 'veg' => true, 'addons' => ['Cheese Slice' => 25]],
                    ['name' => ['en' => 'Paneer Burger', 'hi' => 'पनीर बर्गर'], 'price' => 130, 'veg' => true, 'addons' => ['Cheese Slice' => 25]],
                    ['name' => ['en' => 'Chicken Burger', 'hi' => 'चिकन बर्गर'], 'price' => 150, 'veg' => false, 'addons' => ['Cheese Slice' => 25, 'Extra Patty' => 60]],
                    ['name' => ['en' => 'French Fries', 'hi' => 'फ्रेंच फ्राइज़'], 'price' => 110, 'veg' => true, 'variants' => ['Regular' => 0, 'Large' => 50], 'addons' => ['Peri Peri' => 15, 'Cheese Dip' => 40]],
                    ['name' => ['en' => 'Veg Sandwich', 'hi' => 'वेज सैंडविच'], 'price' => 100, 'veg' => true, 'variants' => ['Plain' => 0, 'Grilled' => 20], 'addons' => ['Cheese' => 25]],
                    ['name' => ['en' => 'Samosa', 'hi' => 'समोसा'], 'price' => 30, 'veg' => true, 'variants' => ['1 Pc' => 0, '2 Pcs' => 25]],
                    ['name' => ['en' => 'Bread Pakoda', 'hi' => 'ब्रेड पकौड़ा'], 'price' => 40, 'veg' => true],
                ],
            ],
            [
                'name' => ['en' => 'Desserts', 'hi' => 'मिठाई'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Gulab Jamun', 'hi' => 'गुलाब जामुन'], 'price' => 120, 'veg' => true, 'variants' => ['2 Pcs' => 0, '4 Pcs' => 100]],
                    ['name' => ['en' => 'Rasmalai', 'hi' => 'रसमलाई'], 'price' => 140, 'veg' => true],
                    ['name' => ['en' => 'Gajar Ka Halwa', 'hi' => 'गाजर का हलवा'], 'price' => 130, 'veg' => true],
                    ['name' => ['en' => 'Kulfi Falooda', 'hi' => 'कुल्फी फालूदा'], 'price' => 150, 'veg' => true],
                    ['name' => ['en' => 'Moong Dal Halwa', 'hi' => 'मूंग दाल हलवा'], 'price' => 140, 'veg' => true],
                    ['name' => ['en' => 'Ice Cream', 'hi' => 'आइसक्रीम'], 'price' => 90, 'veg' => true, 'variants' => ['Vanilla' => 0, 'Chocolate' => 10, 'Butterscotch' => 10]],
                    ['name' => ['en' => 'Brownie with Ice Cream'], 'price' => 180, 'veg' => true],
                ],
            ],
            [
                'name' => ['en' => 'Beverages', 'hi' => 'पेय'],
                'station' => Station::Bar,
                'items' => [
                    ['name' => ['en' => 'Masala Chai', 'hi' => 'मसाला चाय'], 'price' => 40, 'veg' => true],
                    ['name' => ['en' => 'Filter Coffee', 'hi' => 'फिल्टर कॉफी'], 'price' => 60, 'veg' => true],
                    ['name' => ['en' => 'Sweet Lassi', 'hi' => 'मीठी लस्सी'], 'price' => 80, 'veg' => true, 'variants' => ['Regular' => 0, 'Large' => 40]],
                    ['name' => ['en' => 'Namkeen Lassi', 'hi' => 'नमकीन लस्सी'], 'price' => 70, 'veg' => true],
                    ['name' => ['en' => 'Fresh Lime Soda', 'hi' => 'फ्रेश लाइम सोडा'], 'price' => 70, 'veg' => true, 'variants' => ['Sweet' => 0, 'Salted' => 0, 'Mix' => 0]],
                    ['name' => ['en' => 'Cold Coffee', 'hi' => 'कोल्ड कॉफी'], 'price' => 110, 'veg' => true, 'addons' => ['Ice Cream Scoop' => 40]],
                    ['name' => ['en' => 'Masala Chaach', 'hi' => 'मसाला छाछ'], 'price' => 50, 'veg' => true],
                    ['name' => ['en' => 'Virgin Mojito'], 'price' => 130, 'veg' => true],
                    ['name' => ['en' => 'Blue Lagoon Mocktail'], 'price' => 140, 'veg' => true],
                    ['name' => ['en' => 'Soft Drink', 'hi' => 'सॉफ्ट ड्रिंक'], 'price' => 40, 'veg' => true, 'variants' => ['Can' => 20, 'Bottle 750ml' => 40]],
                    ['name' => ['en' => 'Mineral Water', 'hi' => 'मिनरल वाटर'], 'price' => 20, 'veg' => true],
                ],
            ],
            [
                'name' => ['en' => 'Shakes & Juices', 'hi' => 'शेक और जूस'],
                'station' => Station::Bar,
                'items' => [
                    ['name' => ['en' => 'Mango Shake', 'hi' => 'मैंगो शेक'], 'price' => 120, 'veg' => true, 'addons' => ['Ice Cream Scoop' => 40]],
                    ['name' => ['en' => 'Banana Shake', 'hi' => 'बनाना शेक'], 'price' => 100, 'veg' => true],
                    ['name' => ['en' => 'Chocolate Shake', 'hi' => 'चॉकलेट शेक'], 'price' => 130, 'veg' => true, 'addons' => ['Ice Cream Scoop' => 40]],
                    ['name' => ['en' => 'Oreo Shake', 'hi' => 'ओरियो शेक'], 'price' => 150, 'veg' => true],
                    ['name' => ['en' => 'Fresh Orange Juice', 'hi' => 'संतरे का जूस'], 'price' => 110, 'veg' => true],
                    ['name' => ['en' => 'Mixed Fruit Juice', 'hi' => 'मिक्स फ्रूट जूस'], 'price' => 120, 'veg' => true],
                    ['name' => ['en' => 'Watermelon Juice', 'hi' => 'तरबूज का जूस'], 'price' => 90, 'veg' => true],
                ],
            ],
        ];

        foreach ($menu as $categoryIndex => $categoryData) {
            $category = MenuCategory::create([
                'restaurant_id' => $restaurant->id,
                'name' => $categoryData['name'],
                'station' => $categoryData['station'],
                'sort_order' => $categoryIndex,
                'is_active' => true,
            ]);

            foreach ($categoryData['items'] as $itemIndex => $itemData) {
                $item = MenuItem::create([
                    'restaurant_id' => $restaurant->id,
                    'category_id' => $category->id,
                    'name' => $itemData['name'],
                    'price' => $itemData['price'],
                    'veg_flag' => $itemData['veg'],
                    'prep_minutes' => $categoryData['station'] === Station::Bar ? 5 : 15,
                    'sort_order' => $itemIndex,
                    'is_available' => true,
                ]);

                foreach ($itemData['variants'] ?? [] as $variantName => $delta) {
                    ItemVariant::create([
                        'restaurant_id' => $restaurant->id,
                        'item_id' => $item->id,
                        'name' => $variantName,
                        'price_delta' => $delta,
                    ]);
                }

                foreach ($itemData['addons'] ?? [] as $addonName => $price) {
                    ItemAddon::create([
                        'restaurant_id' => $restaurant->id,
                        'item_id' => $item->id,
                        'name' => $addonName,
                        'price' => $price,
                    ]);
                }
            }
        }
    }
}
