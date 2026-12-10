<?php
// Blocks previous winners from re-registering with the same mobile number.

// Matches on the last 9 digits so "0771234567" and "771234567" are the same person.
function is_existing_winner(PDO $pdo, string $phone): bool
{
    $digits = preg_replace('/\D+/', '', $phone);
    if (strlen($digits) < 9) {
        return false;
    }

    $stmt = $pdo->prepare(
        "SELECT 1 FROM bonanza_entries
         WHERE is_winner = 1 AND RIGHT(REPLACE(phone, ' ', ''), 9) = :last9
         LIMIT 1"
    );
    $stmt->execute([':last9' => substr($digits, -9)]);
    return (bool) $stmt->fetchColumn();
}

// True if this number already has an entry in the given weekly batch.
function has_entry_in_batch(PDO $pdo, string $phone, int $batchId): bool
{
    $digits = preg_replace('/\D+/', '', $phone);
    $stmt = $pdo->prepare(
        "SELECT 1 FROM bonanza_entries
         WHERE batch_id = :b AND RIGHT(REPLACE(phone, ' ', ''), 9) = :last9
         LIMIT 1"
    );
    $stmt->execute([':b' => $batchId, ':last9' => substr($digits, -9)]);
    return (bool) $stmt->fetchColumn();
}

function duplicate_block_messages(string $language): array
{
    switch (strtoupper($language)) {
        case 'TA':
            return [
                'title' => 'நீங்கள் ஏற்கனவே பதிவு செய்துவிட்டீர்கள்!',
                'body'  => 'இந்த வார குலுக்கலுக்கு இந்த எண் ஏற்கனவே பதிவு செய்யப்பட்டுள்ளது. ஒரு வாரத்திற்கு ஒரு பதிவு மட்டுமே அனுமதிக்கப்படும். அடுத்த வாரம் மீண்டும் முயற்சி செய்யுங்கள்.',
            ];
        case 'EN':
            return [
                'title' => "You're already registered!",
                'body'  => 'This number is already entered in this week\'s draw. Only one entry per number is allowed each week. Please try again next week.',
            ];
        case 'SI':
        default:
            return [
                'title' => 'ඔබ දැනටමත් ලියාපදිංචි වී ඇත!',
                'body'  => 'මෙම අංකය මෙම සතියේ දිනුම් ඇදීමට දැනටමත් ඇතුළත් කර ඇත. සතියකට අංකයකට ඇතුළත් කිරීමක් පමණක් අවසර ඇත. කරුණාකර ඊළඟ සතියේ නැවත උත්සාහ කරන්න.',
            ];
    }
}

function winner_block_messages(string $language): array
{
    switch (strtoupper($language)) {
        case 'TA':
            return [
                'title' => 'அச்சச்சோ!',
                'body'  => 'நீங்கள் ஏற்கனவே Welloo Always Dinum Bonanza வெற்றியாளர். மற்றவர்களுக்கும் நியாயமான வாய்ப்பு கிடைக்கும் வகையில், நீங்கள் மீண்டும் வெற்றியாளராகும் தகுதி பெறமாட்டீர்கள்.',
                'share' => 'இதை உங்கள் குடும்பத்தினர் மற்றும் நண்பர்களுடன் பகிர்ந்து கொள்ளுங்கள், அவர்களும் வெற்றியாளர்களாகலாம்!',
                'share_btn' => 'WhatsApp மூலம் பகிரவும்',
                'share_text' => 'ஒவ்வொரு வாரமும் Welloo Grinder வெல்லுங்கள்! இலவசமாகப் பதிவு செய்யுங்கள்:',
                'back_btn' => 'திரும்பிச் செல்',
            ];
        case 'EN':
            return [
                'title' => 'Oops!',
                'body'  => "You're already a winner of the Welloo Always Dinum Bonanza, and you will not be entitled to be a winner again, giving others a fair chance to win.",
                'share' => 'Please share this with your family and friends so they could be a winner!',
                'share_btn' => 'Share on WhatsApp',
                'share_text' => 'Win a Welloo Grinder every week! Register free:',
                'back_btn' => 'Back',
            ];
        case 'SI':
        default:
            return [
                'title' => 'අපොයි!',
                'body'  => 'ඔබ දැනටමත් Welloo Always Dinum Bonanza ජයග්‍රාහකයෙකි. අන් අයටද ජයග්‍රහණයට සාධාරණ අවස්ථාවක් ලබාදීම සඳහා, ඔබට නැවත ජයග්‍රාහකයෙකු වීමට සුදුසුකම් නොලැබේ.',
                'share' => 'කරුණාකර මෙය ඔබේ පවුලේ අය සහ මිතුරන් සමඟ බෙදාගන්න, එවිට ඔවුන්ටද ජයග්‍රාහකයන් විය හැක!',
                'share_btn' => 'WhatsApp හරහා බෙදාගන්න',
                'share_text' => 'සෑම සතියකම Welloo Grinder එකක් දිනාගන්න! නොමිලේ ලියාපදිංචි වන්න:',
                'back_btn' => 'ආපසු',
            ];
    }
}
