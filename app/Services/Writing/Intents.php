<?php

namespace App\Services\Writing;

/**
 * What a chat topic can be about, and the words that tell (TopicReader). Each intent lists phrases with a
 * weight; the best total wins, and the earlier intent wins a tie, so the more specific ones come first.
 *  - "leave early": a phrase; its words are taken out of the topic, so the rest says what it is about.
 *  - "=lunch": counts, but stays in the topic ("team lunch" is what the invitation is for).
 *  - "remind+meeting": all of these words, anywhere.
 * Words match with their usual endings (meeting/meetings, ship/shipped) and a typo in longer words.
 */
final class Intents
{
    public const KEYS = [
        'introduce_self' => ['introduce myself' => 8, 'introducing myself' => 8, 'self introduction' => 8, 'introduction of myself' => 8, 'about myself' => 5],
        'farewell_self' => ['my last day' => 7, 'i am leaving the company' => 8, 'i am leaving the team' => 8, 'i will be leaving' => 6, 'i am moving on' => 6, 'my farewell' => 7],
        'resignation' => ['resign' => 6, 'resignation' => 6, 'quit my job' => 6, 'notice period' => 4],
        'sick_leave' => ['sick leave' => 5, 'sick day' => 5, 'medical leave' => 5, 'sick' => 2, 'unwell' => 2, 'fever' => 2, 'not feeling well' => 3, 'feeling unwell' => 3, 'flu' => 1.5, 'ill' => 1.5],
        'early_leave' => ['leave early' => 6, 'leave office early' => 6, 'leave the office early' => 6, 'early leave' => 6, 'go home early' => 6, 'leaving early' => 6, 'early departure' => 5],
        'wfh' => ['work from home' => 6, 'working from home' => 6, 'remote work' => 4, 'work remotely' => 4, 'working remotely' => 4, 'home office' => 4],
        'out_of_office' => ['out of office' => 6, 'out of the office' => 6, 'away from office' => 4, 'out of town' => 4, 'out of station' => 4, 'business trip' => 4, 'away until' => 4, 'auto reply' => 4, 'not available' => 2.5, 'unavailable' => 2.5, 'travelling' => 1.5, 'traveling' => 1.5],
        'condolence' => ['condolence' => 6, 'condolences' => 6, 'passed away' => 6, 'sorry for your loss' => 7, 'rest in peace' => 6, 'rip' => 4, 'death' => 3, 'died' => 3, 'sympathy' => 4, 'innalillahi' => 6],
        'get_well' => ['get well' => 5, 'speedy recovery' => 5, 'recover' => 3, 'recovery' => 3, 'feel better' => 3, 'wish+sick' => 4, 'wish+unwell' => 4, 'wish+hospital' => 4],
        'birthday' => ['happy birthday' => 7, 'birthday' => 5, 'born day' => 4],
        'holiday_notice' => ['office closed' => 6, 'office will be closed' => 7, 'office will remain closed' => 7, 'office off' => 5, 'public holiday' => 6, 'holiday notice' => 7, 'eid holiday' => 7, 'puja holiday' => 7, 'holiday' => 2.5, 'closed' => 2, 'closure' => 3, 'shutdown' => 3],
        'festival_greeting' => ['eid mubarak' => 7, 'ramadan mubarak' => 7, 'ramadan kareem' => 7, 'happy new year' => 7, 'merry christmas' => 7, 'happy holidays' => 7, 'season greetings' => 6, 'happy diwali' => 7, 'shubho noboborsho' => 7, 'durga puja' => 4, 'mubarak' => 4, 'eid' => 2.5, 'ramadan' => 3, 'christmas' => 2.5, 'new year' => 2.5, 'diwali' => 3, 'puja' => 2.5, 'noboborsho' => 4, 'boishakh' => 3, 'pohela' => 3, 'festival' => 3, 'greetings' => 2, 'victory day' => 4, 'independence day' => 4, 'mother language day' => 5],
        'meeting_reminder' => ['meeting reminder' => 6, 'remind+meeting' => 6, 'reminder+meeting' => 6, 'forget+meeting' => 6, 'remind+call' => 5],
        'reschedule' => ['reschedule' => 5, 'rearrange' => 4, 'postpone+meeting' => 6, 'move+meeting' => 5, 'shift+meeting' => 5, 'change+meeting' => 5, 'bring forward' => 4, 'prepone' => 5, 'new time' => 3],
        'cancel_meeting' => ['cancel+meeting' => 7, 'cancel+call' => 6, 'cancel+session' => 6, 'called off' => 4],
        'apology_late_reply' => ['late reply' => 6, 'late response' => 6, 'delayed response' => 6, 'delayed reply' => 6, 'slow reply' => 6, 'reply late' => 6, 'replying late' => 6, 'responding late' => 6, 'late to reply' => 6, 'sorry+reply' => 5, 'sorry+response' => 5],
        'extension' => ['extension' => 5, 'extend' => 4, 'more time' => 5, 'extra time' => 5, 'additional time' => 5, 'extend deadline' => 6, 'push the deadline' => 6, 'more+days' => 4.5, 'extra+days' => 4.5, 'more+day' => 4.5, 'more+hours' => 4],
        'delay' => ['delay' => 3.5, 'behind schedule' => 5, 'running behind' => 4, 'late delivery' => 5, 'not ready' => 3, 'take longer' => 4, 'taking longer' => 4, 'postpone' => 3, 'pushed back' => 4],
        'leave' => ['leave' => 2.5, 'leave request' => 5, 'leave application' => 5, 'apply for leave' => 5, 'apply leave' => 5, 'annual leave' => 5, 'casual leave' => 5, 'personal leave' => 5, 'emergency leave' => 5, 'maternity leave' => 5, 'paternity leave' => 5, 'leave of absence' => 5, 'day off' => 4, 'off day' => 4, 'time off' => 4, 'days off' => 4, 'vacation' => 3, 'absent' => 3, 'absence' => 3, 'cannot come' => 3, 'will not come' => 3, 'not coming' => 3, 'not be able to come' => 4, 'unable to come' => 3, 'take holiday' => 4, 'holiday request' => 5, 'approve+leave' => 6],
        'late' => ['running late' => 5, 'be late' => 4, 'come late' => 4, 'coming late' => 4, 'arrive late' => 4, 'reach late' => 4, 'late arrival' => 4, 'stuck in traffic' => 4, 'late' => 2, 'on my way' => 3],
        'received' => ['received' => 4, 'receive' => 3, 'receipt' => 3, 'got it' => 4, 'well received' => 5, 'got the' => 2],
        'confirmation' => ['confirm' => 3.5, 'confirmation' => 3.5, 'acknowledge' => 3.5, 'noted' => 3.5, 'confirmed' => 3.5],
        'payment' => ['payment' => 3, '=invoice' => 3, '=bill' => 2, 'billing' => 2, 'dues' => 3, 'due amount' => 4, 'outstanding' => 2, 'overdue' => 3, 'pay' => 2, 'paid' => 1.5, 'reimbursement' => 3, 'refund' => 2.5, 'remittance' => 3, 'payment reminder' => 6],
        'order_shipped' => ['shipped' => 4.5, 'dispatched' => 4.5, 'sent out' => 3, 'on the way' => 3, 'out for delivery' => 5],
        'order_delivered' => ['delivered' => 4.5, 'delivery done' => 5, 'arrived' => 3],
        'order_update' => ['=order' => 2, '=shipment' => 3, 'shipping' => 2.5, 'dispatch' => 3, '=delivery' => 2.5, 'courier' => 3, 'tracking' => 3, '=parcel' => 3, '=consignment' => 3, '=container' => 2, '=purchase order' => 3, 'order status' => 5, 'order update' => 6],
        'quotation' => ['quotation' => 5, 'quote' => 4, 'price list' => 5, 'pricing' => 3, 'price' => 2.5, 'rates' => 2, 'cost estimate' => 5, 'costing' => 3, 'proforma' => 4],
        'handover' => ['handover' => 6, 'hand over' => 6, 'handing over' => 6, 'take over' => 3, 'taking over' => 3, 'cover for me' => 5, 'cover my work' => 6, 'in my absence' => 3, 'responsibilities' => 2],
        'training' => ['training' => 4.5, 'workshop' => 4.5, 'seminar' => 4.5, 'webinar' => 4.5, 'orientation' => 3.5, 'course' => 2],
        'invitation' => ['invite' => 3.5, 'invitation' => 4, 'invited' => 3.5, '=party' => 3.5, '=event' => 2.5, '=celebration' => 3, '=lunch' => 2.5, '=dinner' => 3, '=gathering' => 3, '=get together' => 3, '=picnic' => 3, '=iftar' => 3, '=outing' => 3, '=team building' => 3, 'join us' => 3],
        'meeting' => ['meeting' => 2.5, 'meet' => 2, 'video call' => 3, '=zoom' => 2, 'google meet' => 3, 'call' => 1, 'discussion' => 2, 'discuss' => 2, 'catch up' => 2.5, 'sync' => 2, 'conference' => 2, 'schedule a meeting' => 4, 'set up a meeting' => 4, 'arrange a meeting' => 4],
        'follow_up' => ['follow up' => 5, 'following up' => 5, 'followup' => 5, 'any update' => 4, 'checking in' => 3.5, 'check in' => 2.5, 'status of' => 2.5, 'pending' => 1.5, 'no reply' => 3, 'no response' => 3, 'still waiting' => 4, 'waiting for' => 2.5, 'heard back' => 3],
        'reminder' => ['remind' => 3, 'reminder' => 3, 'deadline' => 3, 'due date' => 3, 'do not forget' => 4, 'friendly reminder' => 5, 'gentle reminder' => 5],
        'completed' => ['completed' => 4, 'complete' => 2.5, 'done' => 3, 'finished' => 4, 'finish' => 2, 'submitted' => 3, 'wrapped up' => 4, 'task completed' => 6, 'work done' => 5, 'ready for review' => 5],
        'status_update' => ['status update' => 6, 'progress update' => 6, 'progress report' => 6, 'daily update' => 5, 'weekly update' => 5, 'work update' => 5, 'progress' => 3, 'update on' => 3, 'update' => 2, 'status' => 2, 'on track' => 3],
        'apology' => ['sorry' => 3.5, 'apologize' => 3.5, 'apologise' => 3.5, 'apology' => 3.5, 'apologies' => 3.5, 'my mistake' => 4, 'my fault' => 4, 'mistake' => 2, 'error on my part' => 5, 'forgot' => 2, 'missed' => 1.5],
        'thanks' => ['thank' => 3.5, 'thanks' => 3.5, 'thank you' => 3.5, 'grateful' => 3.5, 'appreciate' => 3.5, 'appreciation' => 3.5, 'gratitude' => 3.5, 'kudos' => 3, 'shout out' => 3],
        'congrats' => ['congratulations' => 5, 'congratulate' => 5, '=promotion' => 3, 'promoted' => 3, '=achievement' => 2.5, '=award' => 2.5, 'well done' => 3.5, 'great job' => 3.5, 'good job' => 3.5, '=milestone' => 2.5, '=anniversary' => 2.5, '=graduation' => 2.5, '=engagement' => 2, '=new role' => 2.5, 'target achieved' => 4, 'achieved' => 2],
        'welcome' => ['welcome' => 4.5, 'new member' => 3.5, 'new joiner' => 3.5, 'new colleague' => 3.5, 'new hire' => 3.5, 'new employee' => 3.5, 'join the team' => 3.5, 'joining' => 1.5, 'joined' => 1.5, 'onboard' => 2, 'on board' => 2],
        'farewell' => ['farewell' => 5, 'goodbye' => 4.5, 'good bye' => 4.5, 'last day' => 4, 'leaving the company' => 5, 'leaving the team' => 5, 'moving on' => 3, 'send off' => 3, 'retire' => 3.5, 'retirement' => 3.5],
        'introduction' => ['introduce' => 4.5, 'introduction' => 4.5, 'introducing' => 4.5, 'meet our' => 3.5],
        'launch' => ['launch' => 4, 'launching' => 4, 'go live' => 4, 'going live' => 4, 'unveil' => 4, '=new collection' => 1.5, '=new product' => 1.5, '=new arrival' => 1.5, '=new arrivals' => 1.5, 'release' => 2.5],
        'announcement' => ['announce' => 4, 'announcement' => 4, 'notice' => 3, 'inform everyone' => 4, 'inform all' => 4, 'let everyone know' => 4, 'attention' => 2, '=new policy' => 4, '=policy' => 2.5, '=new rule' => 4, '=new rules' => 4, '=rules' => 2, 'important update' => 4, 'news' => 2, '=new system' => 3, '=new process' => 3, 'effective from' => 3],
        'approval' => ['approval' => 4.5, 'approve' => 4.5, 'permission' => 3, 'sign off' => 3, 'authorize' => 3.5, 'authorise' => 3.5, 'authorization' => 3.5, 'go ahead' => 2.5, 'green light' => 3.5],
        'feedback' => ['feedback' => 4.5, 'your thoughts' => 3.5, 'thoughts on' => 3.5, 'opinion' => 3, 'suggestion' => 2.5, 'suggestions' => 2.5, 'comments' => 2, 'input' => 2, 'what do you think' => 4.5],
        'help' => ['help' => 3.5, 'assist' => 3.5, 'assistance' => 3.5, 'stuck' => 3.5, 'need help' => 5, 'guidance' => 2.5, 'advice' => 2.5, 'support' => 1.5],
        'issue' => ['issue' => 3, 'problem' => 3.5, 'bug' => 3.5, 'error' => 3, 'not working' => 5, 'broken' => 3.5, 'complaint' => 3.5, 'complain' => 3.5, 'defect' => 3.5, 'defective' => 3.5, 'damaged' => 3.5, 'damage' => 3, 'faulty' => 3.5, 'quality issue' => 6, 'crashed' => 3.5, 'crashing' => 3.5, 'missing' => 2.5, 'wrong' => 2.5, 'incorrect' => 2.5, 'failed' => 2, 'mismatch' => 3, 'shortage' => 2.5, 'is down' => 4],
        'assign' => ['assign' => 4, 'assigned' => 4, 'assignment' => 3, 'take care of' => 3, 'responsible for' => 3, 'in charge of' => 3, 'delegate' => 3, 'new task' => 3, 'task for you' => 4],
        'request' => ['request' => 1.5, 'please send' => 3, 'send me' => 3, 'please share' => 3, 'can you' => 2, 'could you' => 2, 'would you' => 2, 'kindly' => 1.5, 'i need' => 2, 'need' => 1, 'require' => 1.5, 'required' => 1, 'provide' => 1.5, 'asking for' => 2],
    ];

    /** Intents written to someone else in the chat when the topic names them ("welcome Sarah", "thank Rahim") */
    public const ABOUT_SOMEONE = ['welcome', 'congrats', 'thanks', 'birthday', 'farewell', 'get_well', 'condolence', 'introduction'];

    /** Intents that keep a "!" in a formal message, and get an emoji in a friendly one */
    public const CELEBRATE = ['congrats' => '🎉', 'birthday' => '🎂', 'welcome' => '👋', 'festival_greeting' => '✨', 'thanks' => '🙏', 'launch' => '🚀', 'invitation' => '🎉'];

    /** Topics about the way we work, for a short message to the team ("teamwork", "punctuality") */
    public const THEMES = [
        'teamwork' => [
            'words' => ['teamwork', 'team work', 'team spirit', 'collaboration', 'cooperation', 'working together'],
            'title' => 'teamwork',
            'points' => ['When we support each other and share information openly, we get better results, faster.', 'Every role on the team matters, and our best work happens when we work together.'],
            'action' => 'Let us keep helping one another and keep communication open across departments.',
        ],
        'punctuality' => [
            'words' => ['punctuality', 'punctual', 'being on time', 'on time', 'late coming', 'arrive on time', 'office time', 'office timing'],
            'title' => 'punctuality',
            'points' => ['Being on time for work and meetings shows respect for everyone and keeps our schedule on track.', 'Even small delays add up and affect the whole team.'],
            'action' => 'Please make sure to arrive on time, and let your manager know in advance if you will be late.',
        ],
        'quality' => [
            'words' => ['quality', 'quality control', 'qc', 'product quality', 'standards'],
            'title' => 'quality',
            'points' => ['Quality is what sets us apart, and every detail we check helps keep our customers happy.', 'Catching an issue early is always easier than fixing it later.'],
            'action' => 'Please take the time to double-check your work and flag any quality concerns right away.',
        ],
        'safety' => [
            'words' => ['safety', 'fire safety', 'workplace safety', 'safety rules', 'safe', 'hazard', 'accident'],
            'title' => 'workplace safety',
            'points' => ['Your safety, and the safety of those around you, always comes first.', 'Following the safety guidelines helps prevent accidents and keeps everyone protected.'],
            'action' => 'Please follow all safety procedures and report any hazards immediately.',
        ],
        'communication' => [
            'words' => ['communication', 'communicate', 'transparency'],
            'title' => 'clear communication',
            'points' => ['Clear and timely communication helps us avoid misunderstandings and delays.', 'Keeping everyone informed means problems get solved faster.'],
            'action' => 'Please share updates early, ask questions when something is unclear, and reply to messages promptly.',
        ],
        'customer' => [
            'words' => ['customer service', 'customer satisfaction', 'customer experience', 'customer care', 'customers first'],
            'title' => 'customer service',
            'points' => ['Our customers are at the heart of everything we do.', 'A quick, friendly and helpful response can make a lasting difference.'],
            'action' => 'Let us keep going the extra mile to give every customer a great experience.',
        ],
        'cleanliness' => [
            'words' => ['cleanliness', 'clean', 'hygiene', 'tidy', 'housekeeping', 'clean desk'],
            'title' => 'a clean workplace',
            'points' => ['A clean and tidy workplace is healthier, safer and more pleasant for everyone.', 'Small habits, like clearing your desk at the end of the day, make a big difference.'],
            'action' => 'Please keep your work area organised and help keep shared spaces clean.',
        ],
        'deadlines' => [
            'words' => ['meeting deadlines', 'time management', 'deadlines'],
            'title' => 'meeting deadlines',
            'points' => ['Meeting deadlines keeps our projects on track and builds trust with everyone we work with.', 'Planning ahead and setting priorities makes a big difference.'],
            'action' => 'Please review your upcoming deadlines and raise any concerns early so we can plan together.',
        ],
        'productivity' => [
            'words' => ['productivity', 'productive', 'efficiency', 'efficient'],
            'title' => 'productivity',
            'points' => ['Small improvements in how we plan and organise our day can make a big difference.', 'Focusing on one task at a time often gets more done than juggling many.'],
            'action' => 'Try setting clear priorities each morning and sharing blockers as soon as they come up.',
        ],
        'security' => [
            'words' => ['security', 'data security', 'cyber security', 'cybersecurity', 'password', 'passwords', 'phishing', 'scam'],
            'title' => 'data security',
            'points' => ['Protecting our company and customer data is everyone\'s responsibility.', 'Strong passwords and care with unexpected emails help keep us safe from scams.'],
            'action' => 'Please never share your password, lock your screen when you step away, and report any suspicious emails.',
        ],
        'attendance' => [
            'words' => ['attendance', 'leave policy', 'absenteeism'],
            'title' => 'attendance',
            'points' => ['Regular attendance helps the team plan its work and meet its commitments.', 'Planned leave, requested early, makes it much easier to arrange cover.'],
            'action' => 'Please record your attendance accurately and request leave in advance whenever possible.',
        ],
        'dress_code' => [
            'words' => ['dress code', 'uniform', 'dressing', 'attire', 'id card'],
            'title' => 'the dress code',
            'points' => ['Dressing appropriately reflects our professionalism and our brand.', 'A neat appearance makes a good impression on visitors and customers.'],
            'action' => 'Please follow the company dress code during working hours.',
        ],
        'respect' => [
            'words' => ['respect', 'workplace behaviour', 'workplace behavior', 'behaviour', 'behavior', 'discipline', 'harassment'],
            'title' => 'respect at work',
            'points' => ['A respectful workplace is one where everyone feels valued and heard.', 'How we treat each other shapes the way we work together every day.'],
            'action' => 'Let us continue to treat each other with kindness and professionalism.',
        ],
        'motivation' => [
            'words' => ['motivation', 'motivational', 'keep up the good work', 'hard work', 'great work', 'encouragement'],
            'title' => 'the great work everyone is doing',
            'points' => ['Your hard work and commitment do not go unnoticed.', 'Together, we are making real progress, one step at a time.'],
            'action' => 'Let us keep up the great work and keep supporting one another.',
        ],
    ];

    /** Festivals and days people send greetings for, and the holiday they close the office for */
    public const FESTIVALS = [
        'eid_adha' => ['words' => ['eid ul adha', 'eid-ul-adha', 'eid al adha', 'eid ul azha', 'qurbani', 'korbani'], 'name' => 'Eid-ul-Adha', 'wish' => 'Eid Mubarak',
            'lines' => ['May this Eid-ul-Adha bring peace, happiness and blessings to you and your family.', 'Wishing you and your loved ones a joyful and blessed Eid-ul-Adha.']],
        'eid_fitr' => ['words' => ['eid ul fitr', 'eid-ul-fitr', 'eid al fitr'], 'name' => 'Eid-ul-Fitr', 'wish' => 'Eid Mubarak',
            'lines' => ['May this Eid-ul-Fitr bring joy, peace and prosperity to you and your family.', 'Wishing you and your loved ones a joyful and blessed Eid.']],
        'eid' => ['words' => ['eid'], 'name' => 'Eid', 'wish' => 'Eid Mubarak',
            'lines' => ['May this Eid bring joy, peace and prosperity to you and your family.', 'Wishing you and your loved ones a joyful and blessed Eid.']],
        'ramadan' => ['words' => ['ramadan', 'ramzan', 'ramadhan'], 'name' => 'Ramadan', 'wish' => 'Ramadan Mubarak',
            'lines' => ['Wishing you a blessed and peaceful Ramadan.', 'May this holy month bring you peace, patience and happiness.']],
        'puja' => ['words' => ['durga puja', 'puja', 'pooja', 'bijoya'], 'name' => 'Durga Puja', 'wish' => 'Happy Durga Puja',
            'lines' => ['May this festival bring happiness, prosperity and good health to you and your family.', 'Wishing you a joyful celebration with your loved ones.']],
        'diwali' => ['words' => ['diwali', 'deepavali'], 'name' => 'Diwali', 'wish' => 'Happy Diwali',
            'lines' => ['May the festival of lights fill your life with happiness and success.', 'Wishing you a bright and joyful Diwali with your loved ones.']],
        'christmas' => ['words' => ['christmas', 'xmas', 'boro din'], 'name' => 'Christmas', 'wish' => 'Merry Christmas',
            'lines' => ['Wishing you a joyful holiday season with your loved ones.', 'May your Christmas be filled with warmth, peace and happiness.']],
        'bengali_new_year' => ['words' => ['pohela boishakh', 'pohela baishakh', 'noboborsho', 'boishakh', 'bengali new year', 'bangla new year'], 'name' => 'Pohela Boishakh', 'wish' => 'Shubho Noboborsho',
            'lines' => ['Wishing you a joyful and prosperous Bengali New Year.', 'May the new year bring you happiness, good health and success.']],
        'new_year' => ['words' => ['new year', 'newyear'], 'name' => 'New Year', 'wish' => 'Happy New Year',
            'lines' => ['Wishing you health, happiness and success in the year ahead.', 'May the new year bring you new opportunities and great achievements.']],
        'victory_day' => ['words' => ['victory day', 'bijoy dibosh'], 'name' => 'Victory Day', 'wish' => 'Happy Victory Day',
            'lines' => ['Let us remember and honour the heroes who made this day possible.', 'Wishing everyone a proud and meaningful Victory Day.']],
        'independence_day' => ['words' => ['independence day', 'shadhinota dibosh'], 'name' => 'Independence Day', 'wish' => 'Happy Independence Day',
            'lines' => ['Let us honour the courage and sacrifice behind our freedom.', 'Wishing everyone a proud and meaningful Independence Day.']],
        'language_day' => ['words' => ['mother language day', '21 february', 'ekushey', 'shaheed dibosh', 'language day'], 'name' => 'International Mother Language Day', 'wish' => 'Remembering the Language Martyrs',
            'lines' => ['Today we honour the language martyrs and celebrate every mother tongue.', 'Let us remember the sacrifice that gave us the right to speak our own language.']],
        'holidays' => ['words' => ['holidays', 'holiday season', 'festive season', 'season greetings', 'festival'], 'name' => 'holidays', 'wish' => 'Happy holidays',
            'lines' => ['Wishing you a joyful and relaxing holiday season.', 'May the season bring you rest, joy and time with your loved ones.']],
    ];

    /** Illnesses, for "I have a fever and need some rest" */
    public const ILLNESSES = [
        'a fever' => ['fever', 'high temperature', 'temperature'],
        'the flu' => ['flu', 'influenza'],
        'a bad cold' => ['cold', 'cough', 'sore throat'],
        'a bad headache' => ['headache', 'migraine'],
        'an upset stomach' => ['stomach', 'diarrhea', 'diarrhoea', 'food poisoning', 'vomiting'],
        'dengue' => ['dengue'],
        'COVID-19' => ['covid', 'corona', 'coronavirus'],
        'an injury' => ['injury', 'injured', 'accident', 'fracture', 'sprain'],
        'back pain' => ['back pain', 'backache'],
        'a dental problem' => ['tooth', 'toothache', 'dental', 'dentist'],
        'an eye infection' => ['eye infection', 'conjunctivitis'],
    ];

    /** Plain words for being ill, which say nothing more than "sick" */
    public const SICK_WORDS = ['sick', 'ill', 'unwell', 'not well', 'not feeling well', 'feeling unwell', 'under the weather', 'health issue', 'health problem'];

    /** Reasons, by the words that name them → the phrase that ends a sentence ("… due to heavy traffic") and a short label */
    public const REASONS = [
        ['words' => ['family emergency'], 'phrase' => 'due to a family emergency', 'label' => 'Family emergency'],
        ['words' => ['funeral', 'passed away', 'death in the family', 'death in my family'], 'phrase' => 'due to a death in the family', 'label' => 'Bereavement'],
        ['words' => ['doctor', 'medical appointment', 'medical checkup', 'check up', 'checkup', 'hospital appointment', 'clinic'], 'phrase' => 'due to a medical appointment', 'label' => 'Medical appointment'],
        ['words' => ['hospital'], 'phrase' => 'due to a hospital visit', 'label' => 'Hospital visit'],
        ['words' => ['emergency', 'urgent matter', 'urgent work'], 'phrase' => 'due to an urgent matter', 'label' => 'Urgent matter'],
        ['words' => ['personal reason', 'personal reasons', 'personal work', 'personal matter', 'personal issue', 'personal'], 'phrase' => 'for personal reasons', 'label' => 'Personal reasons'],
        ['words' => ['traffic', 'traffic jam', 'jam', 'stuck in traffic'], 'phrase' => 'due to heavy traffic', 'label' => 'Traffic'],
        ['words' => ['rain', 'raining', 'heavy rain', 'storm', 'flood', 'flooding', 'cyclone', 'bad weather', 'weather'], 'phrase' => 'due to the bad weather', 'label' => 'Bad weather'],
        ['words' => ['hartal', 'strike', 'blockade', 'shutdown'], 'phrase' => 'due to the strike', 'label' => 'Strike'],
        ['words' => ['protest', 'protests', 'unrest', 'curfew'], 'phrase' => 'due to the current situation in the city', 'label' => 'Local unrest'],
        ['words' => ['power cut', 'power outage', 'load shedding', 'loadshedding', 'no electricity', 'electricity', 'no power'], 'phrase' => 'due to a power outage', 'label' => 'Power outage'],
        ['words' => ['internet', 'wifi', 'wi fi', 'network problem', 'network issue', 'connection problem', 'no connection'], 'phrase' => 'due to internet problems', 'label' => 'Internet problems'],
        ['words' => ['transport', 'bus', 'train', 'car broke', 'car broke down', 'bike broke', 'flat tyre', 'flat tire', 'vehicle'], 'phrase' => 'due to a transport problem', 'label' => 'Transport problem'],
        ['words' => ['my wedding', 'my marriage', 'my own wedding'], 'phrase' => 'for my wedding', 'label' => 'Own wedding'],
        ['words' => ['wedding', 'marriage', 'biye'], 'phrase' => 'to attend a family wedding', 'label' => 'Family wedding'],
        ['words' => ['exam', 'exams', 'examination'], 'phrase' => 'due to an exam', 'label' => 'Exam'],
        ['words' => ['moving house', 'shifting house', 'house shifting', 'moving home', 'new house', 'moving to a new house'], 'phrase' => 'as I am moving house', 'label' => 'Moving house'],
        ['words' => ['visa', 'embassy', 'passport'], 'phrase' => 'due to a visa appointment', 'label' => 'Visa appointment'],
        ['words' => ['village', 'hometown', 'home town', 'village home', 'desher bari'], 'phrase' => 'as I need to travel to my hometown', 'label' => 'Visiting hometown'],
        ['words' => ['umrah'], 'phrase' => 'to perform Umrah', 'label' => 'Umrah'],
        ['words' => ['hajj'], 'phrase' => 'to perform Hajj', 'label' => 'Hajj'],
        ['words' => ['client meeting', 'client visit', 'buyer meeting', 'buyer visit', 'factory visit'], 'phrase' => 'due to a client commitment', 'label' => 'Client commitment'],
    ];

    /** Family, for "as my son is unwell" */
    public const FAMILY = ['son', 'daughter', 'child', 'kid', 'baby', 'wife', 'husband', 'mother', 'father', 'mom', 'mum', 'dad', 'parent', 'parents', 'brother', 'sister', 'grandmother', 'grandfather', 'family member'];

    /** Things that are someone's own ("your help", "their promotion") in thanks and congratulations */
    public const PERSONAL_NOUNS = [
        'help', 'support', 'hard work', 'effort', 'efforts', 'work', 'time', 'patience', 'understanding', 'cooperation',
        'guidance', 'feedback', 'promotion', 'achievement', 'success', 'new role', 'new position', 'new job', 'anniversary',
        'work anniversary', 'birthday', 'wedding', 'marriage', 'engagement', 'graduation', 'award', 'performance',
        'dedication', 'contribution', 'contributions', 'kindness', 'quick response', 'reply', 'assistance', 'hospitality',
        'gift', 'advice', 'new baby', 'retirement', 'quick reply', 'prompt reply', 'prompt response', 'quick action',
        'input', 'suggestions', 'commitment', 'leadership', 'presentation', 'results', 'great work', 'excellent work',
    ];

    /** Words after "welcome" or "thank" that aren't someone's name */
    public const NOT_NAMES = [
        'team', 'teams', 'everyone', 'everybody', 'all', 'you', 'him', 'her', 'them', 'us', 'me', 'myself', 'new', 'our',
        'my', 'the', 'a', 'an', 'back', 'to', 'on', 'aboard', 'guys', 'colleagues', 'staff', 'members', 'member', 'sir',
        'madam', 'boss', 'manager', 'eid', 'christmas', 'happy', 'mubarak', 'birthday', 'again', 'and', 'for', 'with', 'at',
        'in', 'about', 'regarding', 'after', 'before', 'soon', 'up', 'please', 'so', 'very', 'much', 'lot', 'god', 'allah',
        'client', 'clients', 'customer', 'customers', 'supplier', 'buyer', 'buyers', 'department', 'hr', 'it', 'this',
        'that', 'today', 'tomorrow', 'yesterday', 'everyone\'s', 'once', 'mail', 'email', 'message', 'note', 'letter',
        'well', 'best', 'good', 'great', 'luck', 'success', 'speedy', 'recovery', 'quick', 'early', 'late', 'farewell',
        'him/her', 'them,', 'onboard', 'people', 'person', 'employee', 'employees', 'intern', 'interns', 'trainee',
        'whole', 'entire', 'wonderful', 'warm', 'warmly', 'heartily', 'new member', 'everyone.', 'dear', 'hi', 'hello',
    ];
}
