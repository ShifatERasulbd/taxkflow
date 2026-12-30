<?php

namespace App\Services\Writing;

/**
 * The sentences a message is built from (ProfessionalWriter), by intent and section:
 *  open: what the message is for · detail: the specifics · note: one more specific (detailed messages, or
 *  standard ones when it carries a detail from the topic) · extra: background (detailed only) · ask: the next
 *  step · close: the last line. "open.formal" / "open.friendly" replace "open" in that tone.
 *  "third": the sentences for a message about someone else in the chat ("Please join me in welcoming Sarah").
 *
 * In a sentence:
 *  {subject}   needed, and written out   ·  {subject|cap} with a capital letter
 *  {?when}     written with a space before it when the topic has it, left out when not
 *  {?about:subject}  the same with a word before it (" about the new collection"); {?,:name} → ", Sarah"
 *  {#at}       needed, but not written    ·  {^at} only when the topic does NOT have it
 * The sentences that use the most of the topic win; "Try another" moves to the next one of those.
 */
final class Templates
{
    private const DEFAULT_CLOSE = [
        'professional' => ['Thank you.'],
        'formal' => ['Thank you for your time.'],
        'friendly' => ['Thanks!'],
    ];

    private const T = [
        'leave' => [
            'label' => 'Leave request',
            'open' => ['I would like to request leave{?duration}{?when}{?because}.', 'I am writing to request leave{?duration}{?when}{?because}.'],
            'open.formal' => ['I would like to formally request leave{?duration}{?when}{?because}.', 'I am writing to request your approval for leave{?duration}{?when}{?because}.'],
            'open.friendly' => ['I would like to take some time off{?duration}{?when}{?because}.', 'I am hoping to take leave{?duration}{?when}{?because}.'],
            'detail' => ['Before I go, I will make sure my pending work is up to date and anything urgent is handed over.', 'I will finish my urgent tasks beforehand and share an update on anything still in progress.'],
            'extra' => ['If anything urgent comes up while I am away, I can be reached by phone.', 'I am happy to arrange cover for my responsibilities during this time.'],
            'ask' => ['Could you please let me know if this is approved?', 'Please let me know if this works for you.', 'I would appreciate your approval when you have a moment.'],
            'close' => ['Thank you for your understanding.', 'Thank you for considering my request.'],
        ],
        'sick_leave' => [
            'label' => 'Sick leave',
            'open' => ['I am not feeling well and will not be able to come to work{?duration}{?when}.', 'Unfortunately, I am unwell and need to take sick leave{?duration}{?when}.'],
            'open.formal' => ['I regret to inform you that I am unwell and will be unable to attend work{?duration}{?when}.', 'I am writing to request sick leave{?duration}{?when}, as I am not feeling well.'],
            'open.friendly' => ['I am feeling unwell, so I will need to take sick leave{?duration}{?when}.', 'Unfortunately, I am under the weather and will not be able to come in{?duration}{?when}.'],
            'detail' => ['I have {illness} and need some rest to recover.', 'I will keep an eye on messages for anything urgent and catch up on my tasks as soon as I am back.', 'I will follow up on my pending tasks as soon as I return.'],
            'note' => ['{#illness}I will keep an eye on messages for anything urgent and catch up on my tasks as soon as I am back.', '{#illness}I will follow up on my pending tasks as soon as I return.'],
            'extra' => ['If needed, I can share a medical certificate when I return.', 'Please let me know if any of my work needs to be passed to someone else in the meantime.'],
            'ask' => ['Please let me know if you need anything from me.', 'Could you please approve my sick leave?'],
            'close' => ['Thank you for your understanding.'],
        ],
        'late' => [
            'label' => 'Running late',
            'open' => ['I wanted to let you know that I will be late{?when}{?because}.', 'I am running late{?when}{?because}.'],
            'open.formal' => ['I would like to inform you that I will be arriving late{?when}{?because}.'],
            'open.friendly' => ['Just a heads-up: I am running a bit late{?when}{?because}.', 'Quick heads-up that I will be a little late{?when}{?because}.'],
            'detail' => ['I expect to arrive {time}.', 'I should be there {time}.', '{^time}I will be there as soon as I can.', '{^time}I will get there as soon as possible.'],
            'ask' => ['If anything urgent comes up before I arrive, please message me here.', 'Please let me know if there is anything I should handle remotely in the meantime.'],
            'close' => ['Apologies for the inconvenience.', 'Sorry for any inconvenience this may cause.'],
        ],
        'early_leave' => [
            'label' => 'Leaving early',
            'open' => ['I would like to request permission to leave early{?when}{?time}{?because}.', 'Would it be possible for me to leave early{?when}{?time}{?because}?'],
            'open.formal' => ['I would like to request your permission to leave early{?when}{?time}{?because}.'],
            'open.friendly' => ['Would it be okay if I left a bit early{?when}{?time}{?because}?'],
            'detail' => ['I will finish my priority tasks before I leave and make sure nothing urgent is left pending.', 'I will wrap up my urgent work before I go and stay reachable by phone.'],
            'ask' => ['Please let me know if that is okay.', 'Could you please confirm if this works for you?'],
            'close' => ['Thank you for your understanding.'],
        ],
        'wfh' => [
            'label' => 'Working from home',
            'open' => ['I would like to work from home{?when}{?because}.', 'I am planning to work remotely{?when}{?because}.'],
            'open.formal' => ['I would like to request permission to work from home{?when}{?because}.'],
            'open.friendly' => ['I am planning to work from home{?when}{?because}.'],
            'detail' => ['I will be available on chat and by phone during regular working hours.', 'I will stay online throughout the day and remain reachable here and by phone.'],
            'extra' => ['All my tasks will continue as planned, and I will join any scheduled meetings online.'],
            'ask' => ['Please let me know if that works for you.', 'Could you please confirm if this is okay?'],
            'close' => ['Thank you.'],
        ],
        'out_of_office' => [
            'label' => 'Out of office',
            'open' => ['I will be out of the office{?when}{?because}.', 'Please note that I will be away{?when}{?because}.'],
            'open.formal' => ['Please be advised that I will be out of the office{?when}{?because}.'],
            'open.friendly' => ['Just a heads-up that I will be away{?when}{?because}.'],
            'detail' => ['During this time, I will have limited access to messages.', 'I will have limited access to chat and email while I am away.'],
            'note' => ['I will reply to messages as soon as I am back.'],
            'ask' => ['For anything urgent, please contact {person}.', '{^person}For anything urgent, please leave a message here and I will respond as soon as I can.'],
            'close' => ['Thank you for your patience.'],
        ],
        'meeting' => [
            'label' => 'Meeting request',
            'open' => ['I would like to schedule a meeting{?with:person}{?to discuss:subject}{?at}.', 'I would like to set up a meeting{?with:person}{?to discuss:subject}{?at}.', 'I would like to invite {you} to a meeting{?with:person}{?about:subject}{?at}.'],
            'open.formal' => ['I would like to request a meeting{?with:person}{?to discuss:subject}{?at}.', 'I would like to invite {you} to a meeting{?with:person}{?regarding:subject}{?at}.'],
            'open.friendly' => ['Can we catch up{?with:person}{?about:subject}{?at}?', 'Let us get together{?with:person}{?to talk about:subject}{?at}.'],
            'detail' => ['We will review where things stand with {subject} and agree on the next steps.', 'The aim is to go over {subject} together and agree on the next steps.', 'We will go over the key points, agree on next steps and confirm who does what.', 'The aim is to review where things stand and agree on the next steps.'],
            'extra' => ['Please bring any updates or questions you would like to raise.', 'If you have any documents to share, please send them before the meeting.'],
            'ask' => ['{#at}Please let me know if this time works for {you}.', '{#at}Please confirm if this time suits {you}.', '{^at}Please let me know what time works best for {you}.', '{^at}Could you share a time that suits {you}?'],
            'close' => ['Looking forward to it.', 'Thank you.'],
        ],
        'meeting_reminder' => [
            'label' => 'Meeting reminder',
            'open' => ['This is a quick reminder about our meeting{?about:subject}{?at}.', 'Just a reminder that we have a meeting{?about:subject}{?at}.'],
            'open.formal' => ['I would like to remind {you} of our scheduled meeting{?regarding:subject}{?at}.'],
            'open.friendly' => ['Quick reminder: we are meeting{?about:subject}{?at}.', 'Just a friendly reminder about our meeting{?about:subject}{?at}.'],
            'detail' => ['Please be on time and come prepared with any updates.', 'Please have your updates ready so we can make the most of the time.'],
            'ask' => ['Please let me know if you are no longer able to attend.', 'If you cannot make it, please let me know in advance.'],
            'close' => ['See you there.', 'Thank you.'],
        ],
        'reschedule' => [
            'label' => 'Reschedule a meeting',
            'open' => ['I need to reschedule our meeting{?about:subject}{?because}.', 'Would it be possible to move our meeting{?about:subject}{?because}?'],
            'open.formal' => ['I regret that I need to reschedule our meeting{?regarding:subject}{?because}.'],
            'open.friendly' => ['Could we move our meeting{?about:subject}{?because}?'],
            'detail' => ['Would {at_np} work for {you} instead?', 'I would like to suggest {at_np} as the new time.', '{^at_np}Please let me know a few times that suit {you}, and I will update the invite.'],
            'ask' => ['Please let me know what works best for {you}.'],
            'close' => ['Sorry for any inconvenience, and thank you for your flexibility.'],
        ],
        'cancel_meeting' => [
            'label' => 'Meeting cancelled',
            'open' => ['I am afraid I need to cancel our meeting{?about:subject}{?at}{?because}.', 'Unfortunately, our meeting{?about:subject}{?at} will need to be cancelled{?because}.'],
            'open.formal' => ['I regret to inform {you} that our meeting{?regarding:subject}{?at} has been cancelled{?because}.'],
            'detail' => ['I will share a new time as soon as possible.', 'We can pick a new time that works for everyone.'],
            'ask' => ['Please let me know if you would like to discuss anything in the meantime.'],
            'close' => ['Apologies for any inconvenience.'],
        ],
        'reminder' => [
            'label' => 'Reminder',
            'open' => [
                'This is a friendly reminder to {action}{?due}.', 'Just a reminder to {action}{?due}.',
                'This is a quick reminder that {statement}.', 'Just a reminder that {statement}.',
                'This is a quick reminder that {subject} is due {due}.', 'Just a reminder that {subject} is due {due}.',
                '{^due}This is a quick reminder about {subject}.', '{^due}Just a reminder about {subject}.',
                'This is a quick reminder that the deadline is {due_np}.',
                '{^subject}{^action}{^statement}{^due}This is a quick reminder about the upcoming deadline.',
            ],
            'open.formal' => [
                'I would like to remind {you} to {action}{?due}.', 'I would like to remind {you} that {statement}.',
                'I would like to remind {you} that {subject} is due {due}.', '{^due}I would like to remind {you} about {subject}.',
                'I would like to remind {you} that the deadline is {due_np}.',
                '{^subject}{^action}{^statement}{^due}I would like to remind {you} about the upcoming deadline.',
            ],
            'detail' => ['Please make sure everything is completed and shared on time.', 'Please let me know if you expect any delays so we can plan around them.'],
            'ask' => ['If you need any help, just let me know.', 'Let me know if anything is unclear.'],
            'close' => ['Thank you.'],
        ],
        'follow_up' => [
            'label' => 'Follow-up',
            'open' => ['I am following up{?on:subject}.', 'I wanted to check in{?on:subject}.'],
            'open.formal' => ['I am writing to follow up{?on:subject}.'],
            'open.friendly' => ['Just checking in{?on:subject}.', 'Just following up{?on:subject}.'],
            'detail' => ['I want to make sure it stays on track.', 'I understand you may be busy, and I just want to make sure it stays on your radar.'],
            'detail.formal' => ['I understand you have many priorities, and I appreciate your time.'],
            'ask' => ['Could you please share an update{?deadline}?', 'Please let me know where things stand{?deadline}.'],
            'close' => ['Thank you.', 'Thanks in advance.'],
        ],
        'status_update' => [
            'label' => 'Status update',
            'open' => ['Here is a quick update{?on:subject}.', 'I would like to share a progress update{?on:subject}.'],
            'open.formal' => ['I would like to provide a progress update{?on:subject}.'],
            'open.friendly' => ['Here is a quick update{?on:subject}.', 'Just a quick update{?on:subject}.'],
            'detail' => ['Work is progressing as planned, and the main tasks are on track.', 'Most of the planned work is complete, and the remaining items are in progress.'],
            'note' => ['We are on track to complete it {due}.', '{^due}There are no blockers at the moment.'],
            'extra' => ['I will share the next update once the remaining items are complete.', 'If anything changes, I will let you know right away.'],
            'ask' => ['Please let me know if you have any questions or would like more details.'],
            'close' => ['Thank you.'],
        ],
        'completed' => [
            'label' => 'Work completed',
            'open' => ['I am pleased to let you know that {subject} has been completed{?when}.', 'Good news: {subject} is now complete.', '{^subject}I am pleased to let you know that the work has been completed{?when}.', '{^subject}Good news: the work is now complete.'],
            'open.formal' => ['I am pleased to inform {you} that {subject} has been completed{?when}.', '{^subject}I am pleased to inform {you} that the work has been completed{?when}.'],
            'open.friendly' => ['Good news: {subject} is all done!', '{^subject}Good news: it is all done!'],
            'detail' => ['Everything has been checked and is ready for review.', 'All the agreed points have been covered.'],
            'ask' => ['Please take a look and let me know if you would like any changes.', 'Please review it when you have a moment and share any feedback.'],
            'close' => ['Thank you for your support.'],
        ],
        'delay' => [
            'label' => 'Delay notice',
            'open' => ['I wanted to let you know that {subject} will be delayed{?delay_by}{?because}.', '{^subject}I wanted to let you know that there will be a slight delay{?delay_by}{?because}.'],
            'open.formal' => ['I regret to inform {you} that {subject} will be delayed{?delay_by}{?because}.', '{^subject}I regret to inform {you} that there will be a delay{?delay_by}{?because}.'],
            'open.friendly' => ['Just a heads-up that {subject} will be delayed {delay_by}{?because}.', 'Just a heads-up that {subject} is running a bit late{?because}.', '{^subject}Just a heads-up that things are running a bit behind{?because}.'],
            'detail' => ['We now expect to complete it {due}.', '{^due}I will share a revised timeline as soon as possible.'],
            'extra' => ['We are doing everything we can to keep the impact to a minimum.', 'I will keep you updated on the progress.'],
            'ask' => ['Please let me know if this affects any of your plans.'],
            'close' => ['Apologies for the inconvenience, and thank you for your patience.'],
        ],
        'extension' => [
            'label' => 'Extension request',
            'open' => ['I would like to request a short extension{?for:subject}{?because}.', 'Would it be possible to extend the deadline{?for:subject}{?because}?'],
            'open.formal' => ['I am writing to request an extension of the deadline{?for:subject}{?because}.'],
            'open.friendly' => ['Could I get a little more time{?for:subject}{?because}?'],
            'detail' => ['I would need {span} to complete it properly.', 'With the extra time, I can deliver it {due}.', 'I want to make sure the work is completed to the right standard.'],
            'ask' => ['Please let me know if this is possible.', 'Please let me know if this works for you.'],
            'close' => ['Thank you for your understanding.'],
        ],
        'apology' => [
            'label' => 'Apology',
            'open' => ['I am sorry that {statement}.', 'I would like to apologise that {statement}.', '{^statement}I would like to apologise for {subject}.', '{^statement}I am sorry for {subject}.', '{^subject}{^statement}I would like to apologise for the inconvenience caused.', '{^subject}{^statement}I am sorry for any trouble this has caused.'],
            'open.formal' => ['Please accept my sincere apologies that {statement}.', '{^statement}Please accept my sincere apologies for {subject}.', '{^subject}{^statement}Please accept my sincere apologies for any inconvenience caused.'],
            'open.friendly' => ['I am really sorry that {statement}.', '{^statement}I am really sorry about {subject}.', '{^subject}{^statement}I am really sorry about that.'],
            'detail' => ['I take full responsibility, and I am already working on putting it right.', 'I understand the trouble this may have caused, and I will make sure it does not happen again.'],
            'ask' => ['Please let me know if there is anything else I can do.'],
            'close' => ['Thank you for your patience and understanding.'],
        ],
        'apology_late_reply' => [
            'label' => 'Apology for a late reply',
            'open' => ['Apologies for the late reply.', 'Sorry for the delayed response.'],
            'open.formal' => ['Please accept my apologies for the delayed response.'],
            'open.friendly' => ['Sorry for the slow reply!', 'Sorry for getting back to you so late.'],
            'detail' => ['I was held up {because}.', '{^because}I have been caught up with other work, but I am on it now.', '{^because}It has been a busy few days, but I am looking into this now.'],
            'note' => ['Regarding {subject}, I will get back to you with the details shortly.'],
            'ask' => ['I will get back to you with a full answer shortly.', 'Please let me know if anything is still pending from my side.'],
            'close' => ['Thank you for your patience.'],
        ],
        'thanks' => [
            'label' => 'Thank you',
            'open' => ['Thank you so much for {subject}.', 'I really appreciate {subject}.', '{^subject}Thank you so much for your help.', '{^subject}I really appreciate your support.'],
            'open.formal' => ['I would like to express my sincere thanks for {subject}.', '{^subject}I would like to express my sincere thanks for your support.'],
            'open.friendly' => ['Thanks a lot for {subject}!', 'Huge thanks for {subject}!', '{^subject}Thanks a lot for your help!'],
            'detail' => ['It made a real difference.', 'It really helped, and I am grateful for your support.'],
            'extra' => ['It is great to have you on the team.', 'Your effort has not gone unnoticed.'],
            'close' => ['Thanks again.', 'Much appreciated.'],
            'close.formal' => ['Thank you once again.'],
            'third' => [
                'open' => ['I would like to thank {person}{?for:subject}.', 'A big thank you to {person}{?for:subject}.'],
                'open.formal' => ['I would like to express my sincere thanks to {person}{?for:subject}.'],
                'open.friendly' => ['A big shout-out to {person}{?for:subject}!', 'Huge thanks to {person}{?for:subject}!'],
                'detail' => ['Their effort made a real difference to the team.', 'Their support has been a great help.'],
                'extra' => ['It is great to have them on the team.'],
                'close' => ['Thank you, {person}!', 'Well done, and thank you, {person}.'],
            ],
        ],
        'congrats' => [
            'label' => 'Congratulations',
            'open' => ['Congratulations on {subject}!', 'Many congratulations on {subject}!', '{^subject}Congratulations!', '{^subject}Many congratulations!'],
            'open.formal' => ['Please accept my warmest congratulations on {subject}.', '{^subject}Please accept my warmest congratulations.'],
            'open.friendly' => ['Huge congratulations on {subject}!', '{^subject}Huge congratulations!'],
            'detail' => ['It is well deserved and a reflection of all your hard work.', 'Your hard work and dedication have truly paid off.'],
            'extra' => ['I am excited to see what you achieve next.', 'Wishing you every success in this next step.'],
            'close' => ['Well done!', 'Wishing you continued success.'],
            'close.formal' => ['Wishing you continued success.'],
            'third' => [
                'open' => ['Please join me in congratulating {person}{?on:subject}!', 'Congratulations to {person}{?on:subject}!'],
                'open.formal' => ['Please join me in congratulating {person}{?on:subject}.'],
                'open.friendly' => ['Big congratulations to {person}{?on:subject}!', 'Let us all congratulate {person}{?on:subject}!'],
                'detail' => ['It is well deserved and reflects their hard work and dedication.', 'Their hard work and commitment have truly paid off.'],
                'extra' => ['We are all looking forward to what they achieve next.'],
                'close' => ['Well done, {person}!', 'Congratulations once again, {person}!'],
            ],
        ],
        'birthday' => [
            'label' => 'Birthday wishes',
            'greet' => false,
            'open' => ['Happy birthday{?,:addressee}!', 'Wishing you a very happy birthday{?,:addressee}!'],
            'open.formal' => ['Wishing you a very happy birthday{?,:addressee}.'],
            'open.friendly' => ['Happy birthday{?,:addressee}!', 'Happy, happy birthday{?,:addressee}!'],
            'detail' => ['I hope you have a wonderful day and a great year ahead.', 'May the year ahead bring you happiness, good health and success.'],
            'close' => ['Enjoy your special day!', 'Have a fantastic day!'],
            'close.formal' => ['Best wishes for the year ahead.'],
            'third' => [
                'greet' => true,
                'open' => ['Please join me in wishing {person} a very happy birthday!', 'Let us all wish {person} a very happy birthday!'],
                'detail' => ['Wishing them a wonderful day and a great year ahead.', 'May the year ahead bring them happiness, good health and success.'],
                'close' => ['Happy birthday, {person}!'],
            ],
        ],
        'welcome' => [
            'label' => 'Welcome message',
            'open' => ['Welcome to {team}{?,:name}!', 'A warm welcome to {team}{?,:name}!'],
            'open.formal' => ['On behalf of everyone, I would like to welcome you to {team}.'],
            'open.friendly' => ['Welcome to {team}{?,:name}!', 'Welcome aboard{?,:name}!'],
            'detail' => ['We are glad to have you with us and look forward to working together.', 'We are excited to have you on board.'],
            'extra' => ['If you have any questions as you settle in, feel free to reach out to me or anyone on the team.', 'Take your time to settle in, and do not hesitate to ask for help.'],
            'close' => ['Welcome aboard!', 'Great to have you here.'],
            'third' => [
                'open' => ['Please join me in welcoming {person} to {team}!', 'I am pleased to introduce {person}, who is joining {team}{?when}.'],
                'open.formal' => ['I am pleased to announce that {person} is joining {team}{?when}.'],
                'open.friendly' => ['Please give a warm welcome to {person}, who is joining {team}{?when}!'],
                'detail' => ['Please take a moment to say hello and help them settle in.', 'Let us all make them feel at home.'],
                'close' => ['Welcome aboard, {person}!'],
            ],
        ],
        'farewell' => [
            'label' => 'Farewell',
            'open' => ['As you move on to your next chapter, I want to thank you for everything.', 'It has been a real pleasure working with you.'],
            'detail' => ['Your hard work and support have meant a lot to the team.', 'You will be greatly missed here.'],
            'extra' => ['Please stay in touch.'],
            'close' => ['Wishing you all the very best for the future.'],
            'third' => [
                'open' => ['As many of you know, {person}\'s last day with us is {when_np}.', '{^when_np}As many of you know, {person} is moving on to a new chapter.'],
                'detail' => ['We thank them for their hard work and wish them all the best for the future.', 'They will be greatly missed by everyone here.'],
                'extra' => ['Please join me in wishing them every success.'],
                'close' => ['All the best, {person}!'],
            ],
        ],
        'farewell_self' => [
            'label' => 'Farewell message',
            'open' => ['{#today}As you may know, today is my last day here.', '{^today}As you may know, my last day here will be {when_np}.', '{^when_np}As you may know, I will soon be moving on to a new chapter.', '{^when_np}I wanted to let you know that I will be leaving the company soon.'],
            'detail' => ['It has been a pleasure working with {you_all}, and I have learned so much along the way.', 'Thank you for your support, guidance and friendship during my time here.'],
            'extra' => ['I will make sure everything is handed over properly before I go.'],
            'ask' => ['Please stay in touch.', 'Let us stay in touch.'],
            'close' => ['Wishing {you_all} the very best.'],
        ],
        'resignation' => [
            'label' => 'Resignation',
            'open' => ['I am writing to inform you of my decision to resign from my position, with my last working day being {when_np}.', '{^when_np}I am writing to inform you of my decision to resign from my position.', 'Please accept this message as formal notice of my resignation, effective {when_np}.', '{^when_np}Please accept this message as formal notice of my resignation.'],
            'detail' => ['This was not an easy decision, and I am grateful for the opportunities I have had here.', 'I truly appreciate the support and guidance I have received during my time with the team.'],
            'extra' => ['I will do everything I can to ensure a smooth handover of my responsibilities.'],
            'ask' => ['Please let me know how you would like me to proceed with the handover.'],
            'close' => ['Thank you for everything.'],
        ],
        'request' => [
            'label' => 'Request',
            'open' => ['Could you please {action}{?at}{?deadline}?', 'Would you be able to {action}{?at}{?deadline}?', 'Could you please share {subject}{?deadline}?', 'Could you please send me {subject}{?deadline}?', '{^action}{^subject}I have a quick request for {you}.'],
            'open.formal' => ['Could you kindly {action}{?at}{?deadline}?', 'I would appreciate it if you could {action}{?at}{?deadline}.', 'Could you kindly share {subject}{?deadline}?', 'I would appreciate it if you could share {subject}{?deadline}.', '{^action}{^subject}I have a request for {you}.'],
            'open.friendly' => ['Could you {action}{?at}{?deadline}, please?', 'When you get a chance, could you {action}{?at}{?deadline}?', 'Could you send over {subject}{?deadline}?', '{^action}{^subject}I have a quick favour to ask.'],
            'detail' => ['This is needed {because}.', 'It will help us move forward with the next steps.', 'This will help me keep things moving on my side.'],
            'ask' => ['Please let me know if you need any more information from me.', 'Let me know if you have any questions.'],
            'close' => ['Thank you in advance.', 'Thanks for your help.'],
        ],
        'help' => [
            'label' => 'Help request',
            'open' => ['Could you please help me{?with:subject}?', 'I would appreciate your help{?with:subject}.'],
            'open.formal' => ['I would be grateful for your assistance{?with:subject}.'],
            'open.friendly' => ['Could you give me a hand{?with:subject}?'],
            'detail' => ['I have made a start, but I would value your input before I go further.', 'A quick look from you would really help me move forward.'],
            'ask' => ['Please let me know when you have a few minutes.', 'Let me know a good time, and I can share the details.'],
            'close' => ['Thank you in advance.', 'Thanks so much.'],
        ],
        'approval' => [
            'label' => 'Approval request',
            'open' => ['I would like to request your approval{?for:subject}.', 'Could you please review and approve {subject}{?deadline}?'],
            'open.formal' => ['I am writing to seek your approval{?for:subject}.'],
            'open.friendly' => ['Could you take a look at {subject} and approve it if everything looks good?', 'Could I get your approval{?for:subject}?'],
            'detail' => ['I have prepared all the details and am happy to walk you through them.', 'Everything is ready to go once it is approved.'],
            'ask' => ['It would be great to have your approval {deadline} so we can stay on schedule.', '{^deadline}Please let me know if you need any more information to make a decision.'],
            'close' => ['Thank you.'],
        ],
        'feedback' => [
            'label' => 'Feedback request',
            'open' => ['I would appreciate your feedback{?on:subject}.', 'Could you please share your thoughts{?on:subject}?'],
            'open.formal' => ['I would be grateful for your feedback{?on:subject}.'],
            'open.friendly' => ['I would love to hear your thoughts{?on:subject}.', 'Could you take a quick look and let me know what you think{?of:subject}?'],
            'detail' => ['Any suggestions on what could be improved would be very helpful.', 'Your input will help make sure it meets everyone\'s expectations.'],
            'ask' => ['If possible, please share your comments {deadline}.', '{^deadline}Please share your comments whenever you have a moment.'],
            'close' => ['Thank you for your time.'],
        ],
        'announcement' => [
            'label' => 'Announcement',
            'open' => ['I would like to let {you} know about {subject}.', 'I would like to share an important update regarding {subject}.', '{^subject}I have an important announcement to share.'],
            'open.formal' => ['I would like to inform everyone about {subject}.', '{^subject}Please note the following important announcement.'],
            'open.friendly' => ['I have some news to share about {subject}!', '{^subject}I have some news to share!'],
            'detail' => ['This will take effect {when}.', '{^when}More details will be shared soon.', '{^when}Please read this carefully and plan accordingly.'],
            'ask' => ['If you have any questions, please feel free to reach out.'],
            'close' => ['Thank you for your attention.', 'Thank you.'],
        ],
        'launch' => [
            'label' => 'Launch announcement',
            'open' => ['I am excited to announce the launch of {subject}{?when}!', 'We are thrilled to share that {subject} is launching{?when}!', '{^subject}I am excited to share some great news about our latest launch{?when}!'],
            'open.formal' => ['I am pleased to announce the launch of {subject}{?when}.', '{^subject}I am pleased to announce our latest launch{?when}.'],
            'detail' => ['A lot of hard work has gone into this, and I want to thank everyone who made it possible.', 'This is an exciting step for us, and it would not have been possible without the whole team.'],
            'extra' => ['Please share it with your contacts and help us spread the word.', 'More details, including images and key information, will be shared shortly.'],
            'ask' => ['If you have any questions or feedback, please let me know.'],
            'close' => ['Thank you all for your hard work!', 'Exciting times ahead!'],
        ],
        'holiday_notice' => [
            'label' => 'Holiday notice',
            'open' => ['Please note that the office will be closed{?for:occasion}{?when}.', 'I would like to let everyone know that the office will remain closed{?for:occasion}{?when}.'],
            'open.formal' => ['This is to inform {you} that the office will remain closed{?for:occasion}{?when}.'],
            'open.friendly' => ['Just a heads-up that the office will be closed{?for:occasion}{?when}.'],
            'detail' => ['{#festival_name}Normal working hours will resume after the holiday.', '{^festival_name}Normal working hours will resume afterwards.', 'Please plan your work accordingly and complete any urgent tasks beforehand.'],
            'extra' => ['For anything urgent during this time, please contact your manager.'],
            'close' => ['Wishing you and your families a joyful {festival_name}!', '{^festival_name}Thank you for your understanding.'],
        ],
        'festival_greeting' => [
            'label' => 'Festival greetings',
            'greet' => false,
            'open' => ['{wish_open}{?,:addressee}!'],
            'detail' => ['{wish_line}'],
            'note' => ['Enjoy the celebrations with your loved ones.'],
            'close' => ['With warm wishes.', 'Best wishes.'],
        ],
        'issue' => [
            'label' => 'Issue report',
            'open' => ['I wanted to let you know that {subject} {problem}.', 'It looks like {subject} {problem}.', 'I would like to report an issue{?with:subject}.', 'I have noticed a problem{?with:subject}.'],
            'open.formal' => ['I would like to report that {subject} {problem}.', 'I am writing to report an issue{?with:subject}.'],
            'open.friendly' => ['Heads-up: {subject} {problem}.', 'Heads-up: there seems to be a problem{?with:subject}.', 'Just flagging an issue{?with:subject}.'],
            'detail' => ['It started {when}.', 'It is affecting our work, so it would be great to get it sorted soon.', 'I can share more details or screenshots if needed.'],
            'ask' => ['Could you please look into it{?deadline}?', 'Please let me know when it can be fixed{?deadline}.'],
            'ask.formal' => ['I would appreciate it if you could look into this{?deadline}.'],
            'close' => ['Thank you for your help.'],
        ],
        'payment' => [
            'label' => 'Payment reminder',
            'open' => ['This is a friendly reminder that the payment{?for:subject} is due{?due}.', 'I am following up on the payment{?for:subject}{?, which is due:due}.'],
            'open.formal' => ['I would like to remind {you} that the payment{?for:subject} is due{?due}.'],
            'open.friendly' => ['Just a quick reminder about the payment{?for:subject}{?, which is due:due}.'],
            'detail' => ['Please let me know once it has been processed.', 'If it has already been paid, please ignore this message, and thank you.'],
            'ask' => ['Could you please confirm the expected payment date?', 'Please let me know if you need a copy of the invoice or any other details.'],
            'close' => ['Thank you for your prompt attention.', 'Thank you.'],
        ],
        'order_update' => [
            'label' => 'Order update',
            'open' => ['I would like to share an update on {subject}.', 'Here is an update on {subject}.', '{^subject}I would like to share an update on the order.'],
            'detail' => ['It is expected to arrive {due}.', '{^due}Everything is progressing as planned.'],
            'ask' => ['Please let me know if you have any questions.', 'If anything is missing or damaged on arrival, please let me know right away.'],
            'close' => ['Thank you.'],
        ],
        'order_shipped' => [
            'label' => 'Order shipped',
            'open' => ['I am pleased to let you know that {subject} has been shipped{?when}.', 'Good news: {subject} has been dispatched{?when}.', '{^subject}I am pleased to let you know that the order has been shipped{?when}.'],
            'detail' => ['It should arrive {due}.', '{^due}I will share the tracking details as soon as they are available.'],
            'ask' => ['Please let me know once it arrives.', 'If anything is missing or damaged on arrival, please let me know right away.'],
            'close' => ['Thank you.'],
        ],
        'order_delivered' => [
            'label' => 'Order delivered',
            'open' => ['I am happy to confirm that {subject} has been delivered{?when}.', '{^subject}I am happy to confirm that the order has been delivered{?when}.'],
            'detail' => ['Please check that everything has arrived in good condition.'],
            'ask' => ['If anything is missing or damaged, please let me know right away.'],
            'close' => ['Thank you.'],
        ],
        'received' => [
            'label' => 'Confirming receipt',
            'open' => ['I have received {subject}, thank you.', 'Thank you, {subject} has been received.', '{^subject}I have received it, thank you.'],
            'open.formal' => ['I would like to confirm that I have received {subject}.', '{^subject}I would like to confirm receipt, thank you.'],
            'open.friendly' => ['Got {subject}, thanks!', '{^subject}Got it, thanks!'],
            'detail' => ['I will review it and get back to you{?deadline}.', 'I will go through it and let you know if I have any questions.'],
            'close' => ['Thank you.'],
        ],
        'confirmation' => [
            'label' => 'Confirmation',
            'open' => ['I am happy to confirm {subject}{?at}.', 'This is to confirm {subject}{?at}.', '{^subject}I can confirm that everything is in place{?at}.'],
            'detail' => ['Everything is in order on my side.', 'Please let me know if anything changes.'],
            'close' => ['Thank you.'],
        ],
        'introduction' => [
            'label' => 'Introduction',
            'open' => ['I would like to introduce {person}, {subject}.', 'Please meet {person}, {subject}.', '{^subject}I would like to introduce {person}.', '{^subject}Please meet {person}.'],
            'detail' => ['{person} will be working closely with us, so please make them feel welcome.', 'I am sure they will be a great addition to the team.'],
            'ask' => ['Please take a moment to say hello.'],
            'close' => ['Welcome, {person}!'],
        ],
        'introduce_self' => [
            'label' => 'Self-introduction',
            'open' => ['I would like to introduce myself: I am {sender}{?from the:department_team}.', 'Let me introduce myself: I am {sender}{?from the:department_team}.'],
            'detail' => ['I look forward to working with {you_all} and helping wherever I can.', 'I am looking forward to getting to know everyone and working together.'],
            'ask' => ['Please feel free to reach out anytime.'],
            'close' => ['Nice to meet {you_all}.'],
        ],
        'invitation' => [
            'label' => 'Invitation',
            'open' => ['I would like to invite {you} to {subject}{?at}.', '{^subject}I would like to invite {you} to join us{?at}.'],
            'open.formal' => ['It is my pleasure to invite {you} to {subject}{?at}.', '{^subject}It is my pleasure to invite {you} to join us{?at}.'],
            'open.friendly' => ['Would you like to join us for {subject}{?at}?', '{^subject}Would you like to join us{?at}?'],
            'detail' => ['It would be great to see you there.', 'It will be a great chance to relax and spend some time together.'],
            'ask' => ['Please confirm your attendance {deadline}.', '{^deadline}Please let me know if you can make it.'],
            'close' => ['Looking forward to seeing you there!'],
        ],
        'training' => [
            'label' => 'Training session',
            'open' => ['I would like to invite {you} to a training session{?on:subject}{?at}.', 'We are holding a training session{?on:subject}{?at}.'],
            'open.formal' => ['I am pleased to invite {you} to a training session{?on:subject}{?at}.'],
            'open.friendly' => ['We are running a training session{?on:subject}{?at}, and it would be great to have {you} there!'],
            'detail' => ['The session will cover the key points and practical tips, with time for questions at the end.', 'It will be a hands-on session with plenty of time for questions.'],
            'extra' => ['Please bring a notebook or laptop if you would like to follow along.'],
            'ask' => ['Please confirm your attendance {deadline}.', '{^deadline}Please confirm your attendance.'],
            'close' => ['Looking forward to seeing you there.'],
        ],
        'handover' => [
            'label' => 'Handover',
            'open' => ['{person} will be taking over {subject}{?when}.', 'I would like to hand over {subject}{?to:handover_to}{?when}.', '{^subject}I would like to hand over my current tasks{?to:handover_to}{?when}.'],
            'detail' => ['I will share all the relevant files, notes and current status so the transition is smooth.', 'I will list the pending items and where each one stands.'],
            'ask' => ['Please let me know if you have any questions; I am happy to walk you through everything.'],
            'close' => ['Thank you for your support.'],
        ],
        'assign' => [
            'label' => 'Task assignment',
            'open' => ['Could you please {action}{?deadline}?', 'I would like you to take care of {subject}{?deadline}.', 'I am assigning {subject} to you{?deadline}.', '{^subject}{^action}I would like to assign a new task to you{?deadline}.'],
            'detail' => ['Please let me know if you need any information or resources to get started.'],
            'ask' => ['Please keep me posted on your progress.'],
            'close' => ['Thank you.'],
        ],
        'quotation' => [
            'label' => 'Quotation request',
            'open' => ['Could you please send us a quotation{?for:subject}{?deadline}?', 'I would like to request a price quotation{?for:subject}.'],
            'open.formal' => ['We would like to request a quotation{?for:subject}.'],
            'detail' => ['Please include the unit price, minimum order quantity and delivery time.', 'Please include the pricing, delivery time and payment terms.'],
            'ask' => ['It would be great to receive it {deadline}.', '{^deadline}Please let me know if you need any more details from our side.'],
            'close' => ['Thank you in advance.'],
        ],
        'condolence' => [
            'label' => 'Condolences',
            'signoff' => 'Warm regards,',
            'open' => ['I am deeply sorry for your loss.', 'Please accept my heartfelt condolences.'],
            'detail' => ['My thoughts are with you and your family at this difficult time.', 'Please take all the time you need.'],
            'extra' => ['If there is anything I can do to help, please do not hesitate to let me know.'],
            'close' => ['With deepest sympathy.'],
            'third' => [
                'open' => ['Our thoughts are with {person} and their family at this difficult time.'],
                'detail' => ['Please keep them in your thoughts and give them the space and support they need.'],
                'close' => ['With deepest sympathy.'],
            ],
        ],
        'get_well' => [
            'label' => 'Get well wishes',
            'open' => ['I am sorry to hear you are not feeling well.', 'Wishing you a speedy recovery.'],
            'detail' => ['Please take all the time you need to rest and get better.', 'Do not worry about work; we have everything covered.'],
            'close' => ['Get well soon!', 'Take care.'],
            'third' => [
                'open' => ['Let us all wish {person} a speedy recovery.', 'I am sorry to share that {person} is unwell, and I am sure we all wish them a speedy recovery.'],
                'detail' => ['Let us make sure their work is covered while they rest.'],
                'close' => ['Get well soon, {person}!'],
            ],
        ],
        'awareness' => [
            'label' => 'Message to the team',
            'open' => ['I would like to take a moment to talk about {subject}.', 'Here is a quick reminder about the importance of {subject}.'],
            'open.friendly' => ['A quick word about {subject}.', 'Just a quick note on {subject}.'],
            'detail' => ['{point1}'],
            'note' => ['{point2}'],
            'ask' => ['{action_line}'],
            'close' => ['Thank you all for your continued effort.', 'Thank you for your cooperation.'],
        ],
        'inform' => [
            'label' => 'Information',
            'open' => ['I would like to let {you} know that {statement}.', 'I wanted to inform {you} that {statement}.'],
            'open.formal' => ['I would like to inform {you} that {statement}.', 'This is to inform {you} that {statement}.'],
            'open.friendly' => ['Just a quick heads-up that {statement}.', 'Just wanted to let {you} know that {statement}.'],
            'detail' => ['Please keep this in mind and plan accordingly.', 'Please take note of this when planning your work.'],
            'ask' => ['If you have any questions, feel free to ask.', 'Please let me know if you have any questions.'],
            'close' => ['Thank you.'],
        ],
        'general' => [
            'label' => 'General message',
            'open' => ['I would like to share a quick update regarding {subject}{?at}.', 'I am reaching out regarding {subject}{?at}.', '{^subject}I wanted to reach out with a quick update{?at}.'],
            'open.formal' => ['I am writing to {you} regarding {subject}{?at}.', '{^subject}I am writing to share a brief update{?at}.'],
            'open.friendly' => ['Just wanted to touch base about {subject}{?at}.', 'A quick note about {subject}{?at}.', '{^subject}Just wanted to touch base{?at}.'],
            'detail' => ['I would like to make sure we are all on the same page and agree on the next steps.', 'It is important that we keep this moving and address any open points.'],
            'extra' => ['Please review the details and share any questions or concerns.', 'I am happy to provide more information if needed.'],
            'ask' => ['Please let me know your thoughts.', 'Could we find a few minutes to discuss it?'],
            'close' => ['Thank you.'],
        ],
    ];

    /** The sentences for an intent (about someone else in the chat: its "third" set, where there is one) */
    public static function for(string $intent, bool $third = false): array
    {
        $set = self::T[$intent] ?? self::T['general'];
        if ($third && isset($set['third'])) {
            return $set['third'] + ['label' => $set['label'], 'signoff' => $set['signoff'] ?? null, 'greet' => $set['third']['greet'] ?? true];
        }

        return $set;
    }

    public static function label(string $intent): string
    {
        return self::T[$intent]['label'] ?? self::T['general']['label'];
    }

    public static function exists(string $intent): bool
    {
        return isset(self::T[$intent]);
    }

    /** @return list<string> */
    public static function defaultClose(string $tone): array
    {
        return self::DEFAULT_CLOSE[$tone] ?? self::DEFAULT_CLOSE['professional'];
    }
}
