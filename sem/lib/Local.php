<?php
// Local & Maps: the signals that bring a local shop calls from Google Maps.
// siteChecks() reads the client's own website (no key needed, part of every audit).
// maps() looks the business up on Google Maps through the Places API (needs GOOGLE_PLACES_API_KEY).

final class Local
{
    /** Adds the "Local & Maps" checks to an audit. $ld = decoded JSON-LD blocks, $links = [['href','text']]. */
    public static function siteChecks(Checks $C, Dom $d, array $ld, array $links, string $mainText): void
    {
        $hrefs = array_map(fn($l) => (string) $l['href'], $links);
        $has = fn(string $re) => (bool) array_filter($hrefs, fn($h) => preg_match($re, $h));

        if ($has('/^tel:/i')) $C->pass('local', 'tap-to-call', 'Tap-to-call phone link', 'Mobile visitors can call in one tap.');
        else $C->fail('local', 'tap-to-call', 'No tap-to-call link', 'high', 'Most local customers are on mobile and want to call straight away.', 'Make the phone number a link: <a href="tel:+15550100123">+1 555 010 0123</a>, in the header and footer.');

        if ($has('~^(https?://)?(wa\.me|api\.whatsapp\.com|chat\.whatsapp\.com|web\.whatsapp\.com)|^whatsapp:~i')) $C->pass('local', 'whatsapp', 'WhatsApp link', 'Visitors can message you on WhatsApp.');
        else $C->warn('local', 'whatsapp', 'No WhatsApp button', 'low', 'In many countries customers prefer WhatsApp to a call or a form. Skip this if yours do not use it.', 'Add a WhatsApp button: <a href="https://wa.me/15550100123">Chat on WhatsApp</a>.');

        $mapLink = $has('~(google\.[a-z.]+/maps|maps\.google\.|maps\.app\.goo\.gl|goo\.gl/maps|g\.page/)~i');
        $mapEmbed = (bool) $d->all('//iframe[contains(@src,"google.com/maps") or contains(@src,"maps.google.")]');
        if ($mapLink || $mapEmbed) $C->pass('local', 'maps-link', 'Linked to Google Maps', $mapEmbed ? 'A Google Map is embedded on the page.' : 'The page links to the Google Maps listing.');
        else $C->warn('local', 'maps-link', 'No Google Maps link or map', 'medium', 'Customers use the map for directions, and it ties the site to the Maps listing.', 'Embed the Google Map of the shop, or link "Get directions" to the Google Maps listing.');

        $biz = self::localBusiness($ld);
        if (!$biz) {
            $C->warn('local', 'local-schema', 'No LocalBusiness schema', 'medium', 'Google matches the site to the Maps listing more easily with LocalBusiness details.', 'Add LocalBusiness JSON-LD (or a type like Dentist, Restaurant, School) with name, address, telephone, geo and openingHours.');
        } else {
            $missing = array_values(array_filter(['address', 'telephone', 'openingHoursSpecification|openingHours', 'geo'], function ($f) use ($biz) {
                foreach (explode('|', $f) as $k) if (!empty($biz[$k])) return false;
                return true;
            }));
            $names = array_map(fn($f) => explode('|', $f)[0] === 'openingHoursSpecification' ? 'openingHours' : $f, $missing);
            if (!$missing) $C->pass('local', 'local-schema', 'LocalBusiness schema complete', 'Address, phone, hours and map location are all in the schema.');
            else $C->warn('local', 'local-schema', 'LocalBusiness schema is incomplete', count($missing) > 1 ? 'medium' : 'low', 'Missing: ' . implode(', ', $names) . '.', 'Add ' . implode(', ', $names) . ' to the LocalBusiness JSON-LD.', $names);
        }

        // A postcode (US, UK, Canada, or 5-6 digits as in India, Singapore, Germany...) plus a street word means a full address is shown.
        $postcode = preg_match('/\b[A-Z]{2}\s\d{5}(-\d{4})?\b|\b[A-Z]{1,2}\d[A-Z\d]?\s\d[A-Z]{2}\b|\b[A-Z]\d[A-Z]\s?\d[A-Z]\d\b|\b(NSW|VIC|QLD|TAS|ACT)\s\d{4}\b|\b\d{5}\b|\b[1-9]\d{2}\s?\d{3}\b/u', $mainText);
        if (!empty($biz['address']) || ($postcode && preg_match('/(\b(road|street|avenue|ave|lane|drive|boulevard|blvd|highway|suite|floor|square|nagar|salai|main|bazaar|junction|near|opp|district)\b|\b(st|rd|dr)\.|stra(ß|ss)e|சாலை|தெரு|நகர்)/iu', $mainText))) {
            $C->pass('local', 'address', 'Full address shown', 'The page shows a street address with postcode.');
        } else {
            $C->warn('local', 'address', 'Full address not shown', 'medium', 'No street address with postcode found on this page.', 'Show the same name, address and phone as on Google Maps, ideally in the footer of every page.');
        }

        if (preg_match('/(opening hours|working hours|business hours|timings?\b|open\s+(daily|all days|24|from|mon|\d)|\d{1,2}(:\d{2})?\s*(am|a\.m\.)\s*(-|–|to)\s*\d{1,2}(:\d{2})?\s*(pm|p\.m\.)|நேரம்)/iu', $mainText) || !empty($biz['openingHours']) || !empty($biz['openingHoursSpecification'])) {
            $C->pass('local', 'hours', 'Opening hours shown', 'Visitors can see when you are open.');
        } else {
            $C->warn('local', 'hours', 'Opening hours not shown', 'low', 'People check the hours before they visit or call.', 'Show opening hours on the page (and keep them the same as on Google Maps).');
        }
    }

    /** First LocalBusiness-like node in the JSON-LD (incl. @graph), or null. */
    public static function localBusiness(array $ld): ?array
    {
        $found = null;
        $walk = function ($o) use (&$walk, &$found) {
            if ($found || !is_array($o)) return;
            $t = implode(' ', array_map('strval', (array) ($o['@type'] ?? [])));
            if ($t !== '' && preg_match('/LocalBusiness|Store|Restaurant|Dentist|Physician|MedicalClinic|Hospital|Hotel|LodgingBusiness|School|EducationalOrganization|AutoRepair|BeautySalon|HealthAndBeautyBusiness|FoodEstablishment|ProfessionalService|RealEstateAgent|HomeAndConstructionBusiness|Pharmacy|Bakery|CafeOrCoffeeShop|ClothingStore|LegalService|AccountingService/i', $t)) {
                $found = $o;
                return;
            }
            foreach ($o as $v) $walk($v);
        };
        $walk($ld);
        return $found;
    }

    /* ───────── Google Maps (Places API, New) ───────── */

    // Fields billed at the Enterprise SKU (rating, reviews count, phone, website, hours) and Pro (photos, status, maps link).
    // Reviews text and editorial summary are left out on purpose: they cost more and the report doesn't need them.
    const FIELDS = 'places.id,places.displayName,places.formattedAddress,places.rating,places.userRatingCount,places.websiteUri,places.nationalPhoneNumber,places.regularOpeningHours.weekdayDescriptions,places.photos.name,places.businessStatus,places.googleMapsUri,places.primaryTypeDisplayName';

    public static function maps(string $query): array
    {
        $key = (string) Config::get('GOOGLE_PLACES_API_KEY', '');
        if ($key === '') throw new UserError('Maps check needs a GOOGLE_PLACES_API_KEY in config.php. The website checks under "Local & Maps" still work without it.', 503);
        $query = trim($query);
        if (mb_strlen($query) < 3) throw new UserError('Type the business name and town, e.g. "Joe\'s Pizza New York".');

        $cacheFile = sys_get_temp_dir() . '/thedal-maps-' . md5(mb_strtolower($query)) . '.json';
        if (is_file($cacheFile) && time() - filemtime($cacheFile) < 6 * 3600) {
            $c = json_decode((string) file_get_contents($cacheFile), true);
            if ($c) return $c;
        }
        $ch = curl_init('https://places.googleapis.com/v1/places:searchText');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: ' . self::FIELDS],
            CURLOPT_POSTFIELDS => json_encode(['textQuery' => $query, 'languageCode' => 'en', 'pageSize' => 3]),
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $data = $raw ? json_decode($raw, true) : null;
        if ($status !== 200 || !is_array($data)) {
            $msg = $data['error']['message'] ?? "Google Maps returned $status";
            throw new UserError('Maps check failed: ' . $msg, 502);
        }
        $places = array_map([self::class, 'review'], $data['places'] ?? []);
        $out = ['query' => $query, 'fetchedAt' => gmdate('c'), 'places' => $places];
        @file_put_contents($cacheFile, json_encode($out));
        return $out;
    }

    /** Turns one Places result into the profile + a scored checklist. Pure function (tested offline). */
    public static function review(array $p): array
    {
        $rating = isset($p['rating']) ? (float) $p['rating'] : null;
        $count = (int) ($p['userRatingCount'] ?? 0);
        $photos = count($p['photos'] ?? []); // the API returns at most 10
        $hours = $p['regularOpeningHours']['weekdayDescriptions'] ?? [];
        $status = (string) ($p['businessStatus'] ?? '');
        $checks = [];
        $add = function ($id, $title, $st, $detail, $fix = '') use (&$checks) {
            $checks[] = ['id' => $id, 'title' => $title, 'status' => $st, 'detail' => $detail, 'fix' => $fix];
        };

        if ($status === '' || $status === 'OPERATIONAL') $add('status', 'Listing is active', 'pass', 'Google shows the business as open.');
        else $add('status', 'Listing shows as closed', 'fail', "Google marks it $status.", 'Correct the status in Google Business Profile at once: customers think the shop has shut.');

        if ($rating === null || $count === 0) $add('rating', 'No Google rating yet', 'fail', 'Nobody has reviewed this business.', 'Ask happy customers for a review with a short link by message and a QR code at the counter.');
        elseif ($rating >= 4.3) $add('rating', 'Strong rating', 'pass', "Rated $rating from $count reviews.");
        elseif ($rating >= 3.8) $add('rating', 'Rating can improve', 'warn', "Rated $rating. Many people pick places rated 4.3 or more.", 'Reply to every review, fix the common complaint, and ask regular customers to review.');
        else $add('rating', 'Low rating', 'fail', "Rated $rating. This turns customers away.", 'Reply politely to bad reviews, fix the cause, and collect fresh reviews from happy customers.');

        if ($count >= 100) $add('reviews', 'Plenty of reviews', 'pass', "$count reviews.");
        elseif ($count >= 25) $add('reviews', 'Needs more reviews', 'warn', "$count reviews. Leaders in town usually have 100+.", 'Aim for 10 new reviews a month with a review link and counter QR code.');
        else $add('reviews', 'Very few reviews', 'fail', "$count reviews. Google ranks well-reviewed places higher on Maps.", 'Start a review drive: every satisfied customer gets the review link by message.');

        if (!empty($p['nationalPhoneNumber'])) $add('phone', 'Phone number listed', 'pass', $p['nationalPhoneNumber']);
        else $add('phone', 'No phone number', 'fail', 'Customers cannot call from Maps.', 'Add the main phone number in Google Business Profile.');

        if (!empty($p['websiteUri'])) $add('website', 'Website linked', 'pass', $p['websiteUri']);
        else $add('website', 'No website linked', 'warn', 'The listing has no website button.', 'Add the website (or a simple landing page) in Google Business Profile.');

        if ($hours) $add('hours', 'Opening hours set', 'pass', implode(' · ', array_slice($hours, 0, 2)) . (count($hours) > 2 ? ' …' : ''));
        else $add('hours', 'No opening hours', 'fail', 'Google may show "hours unknown", and people go elsewhere.', 'Add regular and holiday hours in Google Business Profile.');

        if ($photos >= 10) $add('photos', 'Good number of photos', 'pass', '10+ photos.');
        elseif ($photos >= 3) $add('photos', 'Few photos', 'warn', "$photos photos.", 'Add fresh photos every month: shop front, inside, products, team.');
        else $add('photos', 'Almost no photos', 'fail', "$photos photos.", 'Add at least 10 clear photos: shop front (so people find it), inside, products, team.');

        $pts = ['pass' => 1, 'warn' => 0.5, 'fail' => 0];
        $score = (int) round(array_sum(array_map(fn($c) => $pts[$c['status']], $checks)) / count($checks) * 100);

        return [
            'id' => $p['id'] ?? '',
            'name' => $p['displayName']['text'] ?? '',
            'address' => $p['formattedAddress'] ?? '',
            'type' => $p['primaryTypeDisplayName']['text'] ?? '',
            'rating' => $rating,
            'reviews' => $count,
            'phone' => $p['nationalPhoneNumber'] ?? null,
            'website' => $p['websiteUri'] ?? null,
            'hours' => $hours,
            'photos' => $photos,
            'status' => $status ?: 'OPERATIONAL',
            'mapsUrl' => $p['googleMapsUri'] ?? null,
            'score' => $score,
            'checks' => $checks,
        ];
    }
}
