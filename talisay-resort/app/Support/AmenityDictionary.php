<?php

namespace App\Support;

class AmenityDictionary
{
    /**
     * Canonical comparison key that collapses spaces, hyphens, and case
     * so "Smart TV", "smart  TV", and "SMART-TV" all match "smarttv".
     */
    public static function canonicalKey(string $name): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower(trim($name)));
    }

    /**
     * Normalize spacing (collapse multiple spaces into a single space).
     */
    public static function normalizeName(string $name): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($name));
    }

    /**
     * Validate that every word in the amenity name is a real English / resort dictionary word.
     * Returns the first invalid word, or null when all words are valid.
     */
    public static function firstInvalidWord(string $text): ?string
    {
        $trimmed = self::normalizeName($text);
        if ($trimmed === '') {
            return null;
        }

        // Split on spaces, hyphens, slashes, commas, parentheses, ampersands, pluses
        $tokens = preg_split('/[\s\-\/,()&+]+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
        if (! $tokens) {
            return $trimmed;
        }

        $dict = self::wordSet();
        $hasAtLeastOneWord = false;

        foreach ($tokens as $rawToken) {
            $clean = trim($rawToken, ".'\"°”’");
            if ($clean === '') {
                continue;
            }

            // Allow numeric measurements like 24, 7, 4k, 5g, 220v, 50m, 32in, 2hp
            if (preg_match('/^\d+(k|g|v|w|m|cm|ft|in|hp|hr|hrs|mbps|gbps|l|ml|kg)?$/i', $clean)) {
                continue;
            }

            $lower = mb_strtolower($clean);
            if (! preg_match('/^[a-z]+$/', $lower)) {
                return $rawToken;
            }

            $hasAtLeastOneWord = true;
            if (! self::isKnownWord($lower, $dict)) {
                return $rawToken;
            }
        }

        return $hasAtLeastOneWord ? null : $trimmed;
    }

    private const KEYBOARD_MASH_SUBSTRINGS = [
        'qwer', 'wert', 'erty', 'rtyu', 'tyui', 'yuio', 'uiop', 'poiu', 'oiuy', 'iuyt', 'uytr', 'ytre', 'trew', 'rewq',
        'asdf', 'sdfg', 'dfgh', 'fghj', 'ghjk', 'hjkl', 'lkjh', 'kjhg', 'jhgf', 'hgfd', 'gfds', 'fdsa',
        'zxcv', 'xcvb', 'cvbn', 'vbnm', 'mnbv', 'nbvc', 'bvcx', 'vcxz',
        'sdsd', 'dfdf', 'fgfg', 'ghgh', 'hjhj', 'jkjk', 'klkl', 'asas', 'dada', 'fafa', 'gaga',
    ];

    private const GIBBERISH_CLUSTERS = [
        'hs', 'dg', 'gd', 'dv', 'vd', 'sd', 'ds', 'df', 'fd', 'fg', 'gf', 'hj', 'jh', 'jk', 'kj',
        'hg', 'gj', 'jg', 'dk', 'kd', 'fk', 'kf', 'dh', 'hd', 'fh', 'hf', 'sg', 'gs', 'zx', 'xz',
        'cv', 'vc', 'vb', 'bv', 'bn', 'nb', 'vx', 'xv', 'zj', 'jz', 'qj', 'jq', 'qk', 'kq', 'qx', 'xq',
        'wv', 'vw', 'wf', 'fw', 'wg', 'gw', 'wj', 'jw', 'wk', 'kw', 'wm', 'mw', 'wp', 'pw',
    ];

    private static function isKnownWord(string $lower, array $dict): bool
    {
        if (isset($dict[$lower])) {
            return true;
        }
        // Plural -s / -es / -ies
        if (str_ends_with($lower, 'ies') && strlen($lower) > 4) {
            $stem = substr($lower, 0, -3).'y';
            if (isset($dict[$stem])) {
                return true;
            }
        }
        if (str_ends_with($lower, 'es') && strlen($lower) > 3) {
            $stem = substr($lower, 0, -2);
            if (isset($dict[$stem]) || isset($dict[$stem.'e'])) {
                return true;
            }
        }
        if (str_ends_with($lower, 's') && strlen($lower) > 3) {
            $stem = substr($lower, 0, -1);
            if (isset($dict[$stem])) {
                return true;
            }
        }
        // Past/adjective -ed
        if (str_ends_with($lower, 'ed') && strlen($lower) > 4) {
            $stem = substr($lower, 0, -2);
            if (isset($dict[$stem]) || isset($dict[$stem.'e'])) {
                return true;
            }
            if (strlen($stem) > 2 && $stem[-1] === $stem[-2] && isset($dict[substr($stem, 0, -1)])) {
                return true;
            }
        }
        // Gerund -ing
        if (str_ends_with($lower, 'ing') && strlen($lower) > 5) {
            $stem = substr($lower, 0, -3);
            if (isset($dict[$stem]) || isset($dict[$stem.'e'])) {
                return true;
            }
            if (strlen($stem) > 2 && $stem[-1] === $stem[-2] && isset($dict[substr($stem, 0, -1)])) {
                return true;
            }
        }
        // Agent -er
        if (str_ends_with($lower, 'er') && strlen($lower) > 4) {
            $stem = substr($lower, 0, -2);
            if (isset($dict[$stem]) || isset($dict[$stem.'e'])) {
                return true;
            }
        }

        return ! self::looksLikeGibberish($lower);
    }

    public static function looksLikeGibberish(string $word): bool
    {
        $len = strlen($word);
        if ($len < 2) {
            return ! in_array($word, ['a', 'i'], true);
        }
        if ($len > 18) {
            return true;
        }
        // Must have at least one vowel
        if (! preg_match('/[aeiouy]/', $word)) {
            return true;
        }
        // 3 identical letters in a row, or repeated 2-3 char chunks (e.g. sdsd, dfdfdf, dudvu)
        if (preg_match('/(.)\1\1/', $word) || preg_match('/(.{2,3})\1/', $word)) {
            return true;
        }
        foreach (self::KEYBOARD_MASH_SUBSTRINGS as $mash) {
            if (str_contains($word, $mash)) {
                return true;
            }
        }
        // 4+ consecutive consonants or 3+ consecutive vowels in an unknown word (e.g. saua)
        if (preg_match('/[^aeiouy]{4,}/', $word) || preg_match('/[aeiouy]{3,}/', $word)) {
            return true;
        }
        foreach (self::GIBBERISH_CLUSTERS as $cluster) {
            if (str_contains($word, $cluster)) {
                return true;
            }
        }
        // Home-row mash ratio: if word has >= 6 letters and > 65% of consonants are home-row (s,d,f,g,h,j,k)
        if ($len >= 6) {
            $consonants = preg_replace('/[aeiouy]/', '', $word);
            $cLen = strlen($consonants);
            if ($cLen >= 4) {
                $homeRow = strlen(preg_replace('/[^sdfghjk]/', '', $consonants));
                if ($homeRow / $cLen >= 0.7) {
                    return true;
                }
            }
        }

        // Count rare consonant transitions
        $allowedClusters = [
            'bl', 'br', 'ch', 'cl', 'cr', 'dr', 'fl', 'fr', 'gl', 'gr', 'kl', 'kr', 'ng', 'nk', 'nt', 'nd',
            'ph', 'pl', 'pr', 'qu', 'sc', 'sh', 'sk', 'sl', 'sm', 'sn', 'sp', 'st', 'str', 'sw', 'th', 'tr',
            'tw', 'wh', 'wr', 'ck', 'ct', 'ft', 'lt', 'lk', 'lp', 'mp', 'nc', 'ns', 'pt', 'RB', 'rc', 'rd',
            'rf', 'rg', 'rk', 'rl', 'rm', 'rn', 'rp', 'rs', 'rt', 'rv', 'rz', 'ts', 'xt',
        ];
        $rare = 0;
        for ($i = 0; $i < $len - 1; $i++) {
            $a = $word[$i];
            $b = $word[$i + 1];
            if (str_contains('aeiouy', $a) || str_contains('aeiouy', $b) || $a === $b) {
                continue;
            }
            if (in_array($a.$b, $allowedClusters, true)) {
                continue;
            }
            $rare++;
        }

        return $rare >= 1;
    }

    /**
     * @return array<int, string>
     */
    public static function words(): array
    {
        return [
            // Connectors, prepositions, articles, common modifiers
            'a', 'an', 'and', 'are', 'area', 'around', 'as', 'at', 'available', 'all', 'access', 'accessible',
            'auto', 'automatic', 'auxiliary', 'attached', 'adjacent', 'additional', 'adjustable', 'adult', 'adults',
            'air', 'aircon', 'airconditioned', 'conditioning', 'conditioner', 'alarm', 'amenity', 'amenities', 'appliance',
            // Bathroom & toiletries
            'backup', 'balcony', 'balconies', 'bamboo', 'barbecue', 'bbq', 'beach', 'beachfront', 'beachside',
            'bicycle', 'bicycles', 'bike', 'bikes', 'bin', 'bins', 'blender', 'bluetooth', 'bonfire', 'breakfast',
            'breeze', 'bright', 'broadband', 'broom', 'buffet', 'bungalow',
            'bath', 'bathroom', 'bathrooms', 'bathtub', 'bathrobe', 'bathrobes', 'basin', 'bidet', 'body', 'brush',
            'bucket', 'bubble', 'bar', 'bars', 'booth', 'bottle', 'bottled', 'bowl', 'box', 'basket',
            'cabana', 'cabanas', 'cabinet', 'cabinets', 'canopy', 'catering', 'chandelier', 'charcoal', 'check',
            'checkin', 'checkout', 'cocktail', 'corkscrew', 'deckchair', 'dehumidifier', 'detergent', 'disinfectant',
            'doormat', 'downstairs', 'earplugs', 'flashlight', 'floater', 'footbath', 'lifebuoy', 'paddleboard',
            'playstation', 'plunge', 'sunlounger', 'ventilator', 'xbox',
            'clean', 'cleaning', 'cleanser', 'cloth', 'clothes', 'closet', 'closets', 'cold', 'comb', 'comfort',
            'conditioner', 'cotton', 'counter', 'countertop', 'crest', 'cubicle', 'cup', 'cups', 'curtain', 'curtains',
            'compact', 'complimentary', 'complete', 'common', 'communal', 'central', 'ceiling', 'ceramic', 'chair', 'chairs',
            'change', 'changing', 'charge', 'charger', 'charging', 'channel', 'channels', 'child', 'children', 'chilled',
            'chiller', 'chrome', 'clock', 'closed', 'clothesline', 'coaster', 'coasters', 'coat', 'coatrack',
            'coffee', 'coffeemaker', 'coin', 'color', 'colored', 'combination', 'comfortable', 'comforter', 'commercial',
            'compact', 'compartment', 'computer', 'concierge', 'concrete', 'condiment', 'condiments', 'conference',
            'connected', 'connecting', 'connection', 'console', 'container', 'continental', 'control', 'controlled',
            'controller', 'convection', 'convenience', 'convertible', 'cook', 'cooker', 'cooking', 'cooktop', 'cookware',
            'cool', 'cooler', 'cooling', 'cord', 'cordless', 'corner', 'cot', 'cottage', 'cottages', 'couch', 'courtyard',
            'cover', 'covered', 'covering', 'cozy', 'crib', 'crystal', 'cupboard', 'cushion', 'cushioned', 'cushions',
            'custom', 'cutlery',
            // Bedding & bedroom
            'bed', 'beds', 'bedding', 'bedroom', 'bedrooms', 'bedside', 'bedspread', 'bench', 'benches', 'blanket',
            'blankets', 'blind', 'blinds', 'blackout', 'board', 'bolster', 'book', 'books', 'bookshelf', 'bunk',
            'bunks', 'built', 'builtin', 'bulb', 'bulbs', 'button', 'buzzer',
            'day', 'daily', 'daybed', 'deck', 'decor', 'decorative', 'deep', 'deluxe', 'desk', 'desks', 'detector',
            'detectors', 'device', 'digital', 'dimmer', 'dimming', 'dine', 'dining', 'direct', 'directory', 'dish',
            'dishes', 'dishwasher', 'dispenser', 'dispensers', 'display', 'disposable', 'divider', 'dock', 'docking',
            'door', 'doors', 'doorbell', 'doorway', 'double', 'down', 'draft', 'drain', 'drape', 'drapes', 'drawer',
            'drawers', 'Carbon', 'dress', 'dresser', 'dressing', 'drink', 'drinking', 'drinks', 'drive', 'driveway',
            'drop', 'dry', 'dryer', 'drying', 'dual', 'duvet', 'duvets', 'dvd',
            // Electronics, TV, Wi-Fi, power
            'cable', 'camera', 'cameras', 'car', 'card', 'carpet', 'carpeted', 'cart', 'case', 'cast', 'casting',
            'cctv', 'cd', 'cell', 'cellular', 'center', 'channel', 'charger', 'charging', 'chromecast', 'circuit',
            'earphone', 'earphones', 'easy', 'eco', 'edge', 'electric', 'electrical', 'electronic', 'elevator',
            'emergency', 'enclosed', 'energy', 'ensuite', 'entertainment', 'entrance', 'entry', 'entryway', 'equipment',
            'espresso', 'essential', 'essentials', 'ethernet', 'evening', 'event', 'exclusive', 'executive', 'exhaust',
            'exit', 'express', 'extended', 'extension', 'exterior', 'extra', 'extractor', 'extinguisher',
            'fan', 'fans', 'fast', 'faucet', 'faucets', 'feature', 'features', 'feather', 'fiber', 'fibre', 'filter',
            'filtered', 'filtering', 'fire', 'fireplace', 'fireproof', 'first', 'aid', 'fitness', 'fixture', 'fixtures',
            'flat', 'flatscreen', 'floor', 'flooring', 'floors', 'flower', 'flowers', 'flush', 'foam', 'fold',
            'foldable', 'folding', 'food', 'foot', 'footrest', 'footstool', 'four', 'frame', 'framed', 'free',
            'freezer', 'fresh', 'fridge', 'friendly', 'front', 'full', 'fully', 'furnished', 'furniture', 'futon',
            // Outdoor, beach, cottage, pool, garden
            'game', 'games', 'gaming', 'garage', 'garden', 'gardens', 'gas', 'gate', 'gated', 'gazebo', 'gear',
            'general', 'generator', 'gentle', 'giant', 'gift', 'glass', 'glasses', 'glassware', 'globe', 'glove',
            'gloves', 'gold', 'golf', 'good', 'gourmet', 'grab', 'granite', 'grass', 'grate', 'green', 'grill',
            'griller', 'grilling', 'ground', 'grounds', 'group', 'guard', 'guarded', 'guest', 'guests', 'guide',
            'gym',
            'hair', 'hairdryer', 'hall', 'hallway', 'hammock', 'hammocks', 'hamper', 'hand', 'handheld', 'handle',
            'handrail', 'hands', 'hanger', 'hangers', 'hanging', 'hard', 'hardwood', 'hat', 'hd', 'hdmi', 'head',
            'headboard', 'headphone', 'headphones', 'headset', 'health', 'heat', 'heated', 'heater', 'heating',
            'heavy', 'height', 'help', 'herb', 'high', 'highchair', 'highspeed', 'hill', 'holder', 'holders', 'home',
            'hook', 'hooks', 'horizon', 'hot', 'hotel', 'hotplate', 'hour', 'hours', 'house', 'housekeeping', 'hub',
            'humidifier', 'hut', 'huts', 'hygiene', 'hypoallergenic',
            'ice', 'icebox', 'icemaker', 'illuminated', 'immersion', 'in', 'included', 'inclusive', 'independent',
            'individual', 'indoor', 'indoors', 'induction', 'infant', 'infinity', 'inflatable', 'info', 'information',
            'infrared', 'initial', 'inner', 'inroom', 'insect', 'inside', 'instant', 'insulated', 'integrated',
            'interactive', 'intercom', 'interior', 'international', 'internet', 'inverter', 'iron', 'ironing', 'island',
            'item', 'items',
            'jacuzzi', 'jar', 'jars', 'jet', 'jets', 'jug', 'juice', 'juicer', 'jumbo', 'junior',
            'karaoke', 'kayak', 'kayaks', 'kettle', 'kettles', 'key', 'keyboard', 'keycard', 'keyless', 'keys', 'kid',
            'kids', 'king', 'kingsize', 'kit', 'kitchen', 'kitchenette', 'Kitchenware', 'kitchenware', 'knife', 'knives',
            'knob',
            'ladle', 'lake', 'lamp', 'lamps', 'lan', 'lanai', 'landline', 'landscape', 'landscaped', 'lantern',
            'lanterns', 'lap', 'laptop', 'large', 'late', 'laundry', 'lavatory', 'lawn', 'layout', 'lcd', 'led',
            'leather', 'left', 'leisure', 'level', 'library', 'life', 'lifeguard', 'lifejacket', 'lift', 'light',
            'lighted', 'lighting', 'lights', 'limited', 'line', 'linen', 'linens', 'liquid', 'list', 'lit', 'living',
            'local', 'lock', 'ishable', 'lockable', 'locker', 'lockers', 'locks', 'loft', 'log', 'long', 'lookout',
            'lotion', 'lounge', 'lounger', 'loungers', 'loveseat', 'low', 'luggage', 'luxury',
            'machine', 'magazine', 'magazines', 'magnetic', 'maid', 'main', 'makeup', 'maker', 'manual', 'map',
            'marble', 'marine', 'massage', 'master', 'mat', 'match', 'matches', 'material', 'mats', 'mattress',
            'mattresses', 'max', 'meal', 'meals', 'media', 'medical', 'medicine', 'medium', 'meeting', 'memory',
            'menu', 'mesh', 'metal', 'micro', 'microfiber', 'microphone', 'microphones', 'microwave', 'mild', 'milk',
            'mineral', 'mini', 'minibar', 'minimal', 'mirror', 'mirrors', 'mist', 'mixer', 'mobile', 'modern',
            'modest', 'modular', 'moisture', 'monitor', 'month', 'mop', 'morning', 'mosquito', 'motion', 'motor',
            'mountain', 'mounted', 'mouse', 'movie', 'movies', 'mug', 'mugs', 'multi', 'multipurpose', 'music',
            'name', 'napkin', 'napkins', 'natural', 'nature', 'near', 'nearby', 'neat', 'neck', 'need', 'net',
            'netflix', 'nets', 'network', 'new', 'news', 'newspaper', 'next', 'night', 'nightlight', 'nightly',
            'nightstand', 'nipa', 'no', 'noise', 'non', 'nonsmoking', 'nook', 'normal', 'north', 'note', 'notepad',
            'notes', 'number', 'nursery',
            'oak', 'ocean', 'oceanfront', 'office', 'oil', 'old', 'on', 'one', 'online', 'only', 'open', 'openair',
            'opening', 'optical', 'option', 'optional', 'options', 'or', 'order', 'organic', 'original', 'Orthopedic',
            'orthopedic', 'ottoman', 'out', 'outdoor', 'outdoors', 'outer', 'outlet', 'outlets', 'outside', 'oven',
            'over', 'overhead', 'overnight', 'overview', 'own', 'oxygen',
            'pack', 'package', 'pad', 'padded', 'padding', 'paddle', 'padlock', 'page', 'pail', 'paint', 'painted',
            'pair', 'palm', 'pan', 'panel', 'panels', 'panoramic', 'pans', 'pantry', 'paper', 'parasol', 'park',
            'parking', 'parlor', 'part', 'partial', 'partition', 'party', 'pass', 'passage', 'password', 'path',
            'pathway', 'patio', 'paved', 'pavilion', 'pay', 'peaceful', 'pedestal', 'pen', 'pencil', 'pendant',
            'penthouse', 'people', 'pepper', 'per', 'percent', 'pergola', 'personal', 'pet', 'pets', 'phone',
            'phones', 'photo', 'picnic', 'picture', 'pictures', 'pier', 'pillow', 'pillowcase', 'pillows', 'pin',
            'pine', 'pipe', 'pitcher', 'place', 'placemat', 'placemats', 'plain', 'plan', 'plant', 'planter',
            'plants', 'plastic', 'plate', 'plates', 'platform', 'play', 'player', 'playground', 'playpen', 'plaza',
            'plentiful', 'plenty', 'plug', 'plugs', 'plush', 'pocket', 'point', 'polished', 'pond', 'pool',
            'poolside', 'porcelain', 'porch', 'port', 'portable', 'ports', 'position', 'post', 'pot', 'pots',
            'pottery', 'pouch', 'powder', 'power', 'powered', 'premium', 'prepared', 'press', 'pressure', 'Primary',
            'primary', 'print', 'printer', 'privacy', 'private', 'pro', 'product', 'products', 'projector', 'propane',
            'property', 'protected', 'protection', 'protective', 'public', 'pull', 'pullout', 'pump', 'pure',
            'purified', 'purifier', 'push',
            'quad', 'quality', 'queen', 'queensize', 'quick', 'quiet', 'quilt', 'quilted',
            'rack', 'racks', 'radiator', 'radio', 'raft', 'rail', 'railing', 'rain', 'rainforest', 'rainshower',
            'raised', 'ramp', 'range', 'rate', 'rattan', 'razor', 'razors', 'reach', 'read', 'reader', 'reading',
            'ready', 'rear', 'reception', 'recessed', 'recliner', 'reclining', 'record', 'recorder', 'recreation',
            'recycling', 'red', 'refill', 'refillable', 'refreshment', 'refreshments', 'refrigerator', 'regular',
            'adjustable', 'relax', 'relaxation', 'relaxing', 'relief', 'remote', 'removable', 'rental', 'repellent',
            'request', 'reserved', 'residential', 'resort', 'rest', 'restaurant', 'restroom', 'retractable', 'retro',
            'return', 'reusable', 'reverse', 'revolving', 'rice', 'rich', 'ride', 'right', 'ring', 'rinse', 'river',
            'road', 'robe', 'robes', 'rock', 'rocker', 'rocking', 'rod', 'roll', 'rollaway', 'roller', 'rolling',
            'roof', 'rooftop', 'room', 'rooms', 'rope', 'rose', 'rotating', 'round', 'router', 'row', 'royal',
            'rubber', 'rug', 'rugs', 'rule', 'rules', 'run', 'running', 'rustic',
            'safe', 'safety', 'salad', 'salon', 'salt', 'saltwater', 'sand', 'sandal', 'sandals', 'sandy',
            'sanitary', 'sanitizer', 'satellite', 'satin', 'sauce', 'saucepan', 'sauna', 'scale', 'scenic', 'scent',
            'scented', 'schedule', 'screen', 'screens', 'sea', 'seaside', 'season', 'seasonal', 'seat', 'seating',
            'seats', 'second', 'secondary', 'section', 'sectional', 'secure', 'security', 'select', 'selection',
            'self', 'semi', 'sensor', 'sensors', 'separate', 'separated', 'series', 'serve', 'server', 'service',
            'services', 'serving', 'set', 'sets', 'setting', 'setup', 'seven', 'sewing', 'shade', 'shaded', 'shades',
            'shallow', 'shampoo', 'shared', 'shaver', 'shaving', 'shed', 'Satin', 'sheet', 'sheets', 'shelf',
            'shelves', 'schell', 'shelter', 'sheltered', 'shelving', 'shield', 'shine', 'shoe', 'shoes', 'shop',
            'shore', 'shoreline', 'short', 'shower', 'showerhead', 'showers', 'shuttle', 'shutter', 'shutters',
            'side', 'sideboard', 'sidewalk', 'sight', 'sign', 'signal', 'signature', 'silent', 'silk', 'silver',
            'silverware', 'simple', 'single', 'sink', 'sinks', 'sit', 'sitting', 'six', 'size', 'sized', 'king',
            'skillet', 'sky', 'skylight', 'sleep', 'sleeper', 'sleeping', 'slide', 'slider', 'sliding', 'slip',
            'slipper', 'slippers', 'slow', 'small', 'smart', 'smoke', 'smoker', 'smoking', 'smooth', 'snack',
            'snacks', 'snorkel', 'snorkeling', 'soak', 'soaking', 'soap', 'soaps', 'socket', 'sockets', 'soda',
            'sofa', 'sofabed', 'soft', 'solar', 'solid', 'sound', 'soundbar', 'soundproof', 'soundproofing', 'soup',
            'south', 'souvenir', 'spa', 'space', 'spacious', 'spare', 'sparkling', 'spatula', 'speaker', 'speakers',
            'special', 'specialty', 'speed', 'spice', 'spices', 'Spiral', 'spiral', 'split', 'sponge', 'spoon',
            'spoons', 'sport', 'sports', 'spot', 'spotlight', 'spots', 'spout', 'spray', 'sprayer', 'spread',
            'spring', 'sprinkler', 'square', 'staff', 'stage', 'stain', 'stainless', 'stair', 'staircase', 'stairs',
            'stall', 'stand', 'standard', 'standing', 'star', 'start', 'starter', 'station', 'stay', 'steak',
            'steam', 'steamer', 'steel', 'step', 'steps', 'stereo', 'stick', 'still', 'stir', 'stone', 'stool',
            'stools', 'stop', 'storage', 'store', 'storm', 'story', 'stove', 'stovetop', 'straight', 'strainer',
            'strap', 'straw', 'stream', 'streaming', 'street', 'strength', 'stretch', 'strip', 'strong', 'structure',
            'studio', 'study', 'style', 'stylish', 'subwoofer', 'sugar', 'suite', 'suites', 'summer', 'sun',
            'sunbed', 'sunbeds', 'sundeck', 'sunlight', 'sunny', 'sunrise', 'sunset', 'sunshade', 'super', 'superior',
            'Jar', 'supplies', 'supply', 'support', 'surf', 'surface', 'surfboard', 'surge', 'surround', 'suspended',
            'sustainable', 'sweep', 'sweet', 'swim', 'swimming', 'swing', 'swings', 'switch', 'switches', 'swivel',
            'system', 'systems',
            'table', 'tablecloth', 'tables', 'tablet', 'tableware', 'tall', 'tank', 'tap', 'tape', 'taps', 'tarp',
            'tea', 'teacup', 'teak', 'teapot', 'teaspoon', 'tech', 'technical', 'telephone', 'television', 'temp',
            'temperature', 'tempered', 'ten', 'tent', 'tents', 'terminal', 'terrace', 'textured', 'the', 'theater',
            'theatre', 'theme', 'thermal', 'thermos', 'thermostat', 'thick', 'thin', 'three', 'throw', 'tile',
            'tiled', 'tiles', 'tilt', 'timber', 'time', 'timer', 'tinted', 'tissue', 'tissues', 'to', 'toast',
            'toaster', 'toilet', 'toiletries', 'toiletry', 'toilets', 'tongs', 'tool', 'tools', 'tooth', 'toothbrush',
            'toothpaste', 'top', 'topper', 'torch', 'total', 'touch', 'tour', 'tourist', 'towel', 'towels', 'tower',
            'town', 'toy', 'toys', 'track', 'traditional', 'trail', 'transfer', 'transformer', 'translucent',
            'transparent', 'transport', 'trash', 'travel', 'tray', 'trays', 'treat', 'treatment', 'tree', 'trees',
            'trellis', 'trim', 'triple', 'tripod', 'trolley', 'tropical', 'trough', 'truck', 'trunk', 'tub', 'tube',
            'tumble', 'tumbler', 'tumblers', 'tuner', 'turndown', 'tv', 'tvs', 'twin', 'two', 'type',
            'umbrella', 'umbrellas', 'under', 'underground', 'underwater', 'unit', 'units', 'universal', 'unlimited',
            'up', 'upper', 'upgraded', 'upholstered', 'upright', 'upscale', 'upstairs', 'urban', 'urn', 'usb', 'use',
            'utensil', 'utensils', 'utility',
            'vacuum', 'valet', 'valley', 'value', 'van', 'vanity', 'vapor', 'variety', 'vase', 'vault', 'vaulted',
            'vegetable', 'vehicle', 'velvet', 'vending', 'vent', 'ventilated', 'ventilation', 'vents', 'venue',
            'veranda', 'verandah', 'vertical', 'vessel', 'video', 'videoke', 'view', 'viewing', 'views', 'villa',
            'village', 'vintage', 'vinyl', 'vip', 'virtual', 'visitor', 'visitors', 'visual', 'voice', 'volleyball',
            'voltage', 'volume',
            'waffle', 'waiter', 'waiting', 'wake', 'wakeup', 'walk', 'walkin', 'walking', 'walkway', 'wall', 'walled',
            'walls', 'wardrobe', 'wardrobes', 'warm', 'warmer', 'warming', 'wash', 'washbasin', 'washer', 'washing',
            'washcloth', 'washcloths', 'washroom', 'waste', 'wastebasket', 'watch', 'water', 'waterfront', 'waterproof',
            'waters', 'waterside', 'wave', 'way', 'weather', 'weatherproof', 'web', 'webcam', 'wedding', 'week',
            'weekend', 'weight', 'welcome', 'well', 'wellness', 'west', 'wet', 'wheel', 'wheelchair', 'whirlpool',
            'white', 'whole', 'wide', 'widescreen', 'wifi', 'win', 'wind', 'window', 'windows', 'wine', 'wineglass',
            'wing', 'winter', 'wire', 'wired', 'wireless', 'with', 'without', 'wok', 'wood', 'wooden', 'woods',
            'work', 'workbench', 'working', 'workspace', 'workstation', 'world', 'wrap', 'writing',
            'yard', 'year', 'yellow', 'yoga', 'youth', 'zone', 'zones',
        ];
    }

    /**
     * @return array<string, true>
     */
    public static function wordSet(): array
    {
        static $set = null;
        if ($set === null) {
            $set = array_fill_keys(array_map('mb_strtolower', self::words()), true);
        }

        return $set;
    }
}
