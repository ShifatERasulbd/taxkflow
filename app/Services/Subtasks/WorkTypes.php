<?php

namespace App\Services\Subtasks;

/**
 * The kinds of work SubtaskPlanner recognises, each with the words that point at it and a plan of
 * steps. A step is [name, description, weight, kind, priority, phase]:
 *  - weight: its share of the task's time, against the plan's other steps;
 *  - kind: plan | research | work | test | review | deliver (reviews go to a second person);
 *  - priority: 1 = kept in the shortest plan … higher = only in more detailed ones;
 *  - phase: s(tart) | m(iddle) | e(nd), for joining two plans ("Design and planning").
 * `{task}` in a description becomes the task's name.
 */
final class WorkTypes
{
    /** A type needs at least this score to count (one clear word in the title scores 3) */
    public const MIN_SCORE = 1.0;

    /** A misspelt word ("panning" for "planning") counts this much of a correct one */
    private const FUZZY = 0.6;

    private const TYPES = [
        'research' => [
            'label' => 'research', 'rank' => 10,
            'keywords' => ['research' => 1, 'analysis' => 1, 'analyse' => 1, 'analyze' => 1, 'analytics' => 0.6,
                'study' => 1, 'investigate' => 1, 'investigation' => 1, 'survey' => 1, 'evaluate' => 1,
                'evaluation' => 1, 'compare' => 0.8, 'comparison' => 0.8, 'benchmark' => 1, 'feasibility' => 1,
                'explore' => 0.6, 'assess' => 0.8, 'assessment' => 0.8, 'competitor' => 1, 'insights' => 0.8,
                'findings' => 0.8, 'market research' => 1.5, 'review' => 0.3],
            'steps' => [
                ['Define the questions & scope', 'Write down what {task} must answer and how the findings will be used.', 0.6, 'plan', 1, 's'],
                ['Collect data & sources', 'Gather the data, documents, interviews or survey answers needed.', 1.6, 'research', 1, 'm'],
                ['Analyse the findings', 'Organise the data, look for patterns and test the main assumptions.', 1.6, 'work', 2, 'm'],
                ['Draw conclusions & recommendations', 'Turn the analysis into clear conclusions and practical next steps.', 0.7, 'work', 4, 'm'],
                ['Review the findings', 'Check the method and the conclusions with a colleague or stakeholder.', 0.4, 'review', 5, 'e'],
                ['Write up & share the results', 'Summarise the results in a short report or presentation and share it.', 0.6, 'deliver', 3, 'e'],
            ],
        ],
        'procurement' => [
            'label' => 'purchasing', 'rank' => 15,
            'keywords' => ['purchase' => 1, 'purchasing' => 1, 'procure' => 1, 'procurement' => 1, 'buy' => 1,
                'buying' => 1, 'order' => 0.6, 'vendor' => 1, 'supplier' => 1, 'quotation' => 1, 'quote' => 0.6,
                'rfq' => 1, 'sourcing' => 1, 'inventory' => 0.7, 'stock' => 0.6, 'material' => 0.6, 'fabric' => 0.6,
                'equipment' => 0.5, 'purchase order' => 1.5],
            'steps' => [
                ['Confirm requirements & quantities', 'Write down exactly what {task} needs: specs, quantities, budget and delivery date.', 0.5, 'plan', 1, 's'],
                ['Request quotations', 'Ask two or three suppliers for prices and delivery times.', 1, 'research', 2, 'm'],
                ['Compare offers & choose a supplier', 'Compare price, quality, terms and lead time, and pick the best offer.', 0.6, 'work', 3, 'm'],
                ['Get approval & place the order', 'Get the purchase approved and send the order to the supplier.', 0.4, 'review', 1, 'm'],
                ['Track the delivery', 'Follow up with the supplier until the goods arrive.', 1.2, 'work', 5, 'm'],
                ['Receive, inspect & record', 'Check the delivery against the order, report any problems and update the records.', 0.4, 'deliver', 4, 'e'],
            ],
        ],
        'planning' => [
            'label' => 'planning', 'rank' => 20,
            'keywords' => ['plan' => 1, 'planning' => 1, 'roadmap' => 1, 'strategy' => 1, 'strategic' => 1,
                'schedule' => 0.6, 'timeline' => 0.8, 'milestone' => 1, 'scope' => 0.7, 'scoping' => 1,
                'proposal' => 0.7, 'blueprint' => 1, 'outline' => 0.5, 'forecast' => 0.6, 'objectives' => 0.6,
                'goals' => 0.5, 'okr' => 1, 'action plan' => 1.5, 'work plan' => 1.5, 'project plan' => 1.5],
            'steps' => [
                ['Define goals & scope', 'Write down what {task} must achieve, what is in and out of scope, and the constraints (budget, people, deadline).', 1, 'plan', 1, 's'],
                ['Collect input from stakeholders', 'Talk to the people involved and gather their requirements, ideas, risks and existing information.', 1, 'research', 4, 's'],
                ['Break the work into milestones', 'List the deliverables, split them into milestones and estimate the effort for each.', 1.2, 'work', 1, 'm'],
                ['Set the schedule, owners & resources', 'Put dates on each milestone, give each an owner and note dependencies and resources needed.', 1, 'work', 2, 'm'],
                ['Identify risks & fallbacks', 'List what could delay or derail the plan and agree how to handle each risk.', 0.6, 'work', 6, 'm'],
                ['Review the plan with stakeholders', 'Walk the stakeholders through the plan, collect feedback and get sign-off.', 0.6, 'review', 3, 'e'],
                ['Share the final plan & kick off', 'Publish the agreed plan where the team can find it and set up the first check-in.', 0.5, 'deliver', 5, 'e'],
            ],
        ],
        'hiring' => [
            'label' => 'hiring', 'rank' => 25,
            'keywords' => ['hire' => 1, 'hiring' => 1, 'recruit' => 1, 'recruitment' => 1, 'recruiting' => 1,
                'interview' => 1, 'candidate' => 1, 'vacancy' => 1, 'position' => 0.5, 'cv' => 1, 'resume' => 0.7,
                'applicant' => 1, 'headhunt' => 1, 'talent' => 0.6, 'staffing' => 1, 'job post' => 1.5,
                'job description' => 1.5, 'job opening' => 1.5],
            'steps' => [
                ['Write the job description', 'Define the role, responsibilities, requirements and salary range.', 0.6, 'plan', 1, 's'],
                ['Post the vacancy & source candidates', 'Publish the job on the chosen channels and reach out to potential candidates.', 1, 'work', 2, 'm'],
                ['Screen CVs & shortlist', 'Review the applications against the requirements and pick the shortlist.', 1, 'work', 1, 'm'],
                ['Interview the candidates', 'Schedule and hold the interviews, with tests where needed, and score each candidate.', 1.5, 'work', 1, 'm'],
                ['Select & make the offer', 'Agree on the best candidate, check references and send the offer.', 0.6, 'review', 3, 'e'],
                ['Prepare onboarding', 'Arrange the contract, accounts, equipment and first-week plan for the new hire.', 0.5, 'deliver', 4, 'e'],
            ],
        ],
        'design' => [
            'label' => 'design', 'rank' => 30,
            'keywords' => ['design' => 1, 'designer' => 1, 'redesign' => 1, 'mockup' => 1, 'mock-up' => 1,
                'wireframe' => 1, 'prototype' => 0.8, 'ui' => 1, 'ux' => 1, 'layout' => 0.8, 'logo' => 1,
                'banner' => 1, 'graphic' => 1, 'graphics' => 1, 'poster' => 1, 'flyer' => 1, 'brochure' => 1,
                'figma' => 1, 'artwork' => 1, 'branding' => 0.8, 'visual' => 0.8, 'illustration' => 1, 'sketch' => 0.7,
                'creative' => 0.6, 'icon' => 0.6, 'typography' => 0.8, 'packaging' => 0.6, 'catalog' => 0.6,
                'catalogue' => 0.6, 'lookbook' => 1, 'mood board' => 1, 'colour' => 0.4, 'color' => 0.4],
            'steps' => [
                ['Gather the brief & references', 'Collect what {task} needs: goals, audience, formats and sizes, brand rules and reference examples.', 0.8, 'research', 1, 's'],
                ['Sketch concepts', 'Explore two or three rough directions (sketches or wireframes) and pick the strongest one.', 1, 'work', 4, 'm'],
                ['Create the design', 'Build the chosen direction in full detail.', 2, 'work', 1, 'm'],
                ['Check consistency & accessibility', 'Check spacing, colours, text sizes and contrast across every screen or format.', 0.5, 'test', 6, 'm'],
                ['Review with stakeholders', 'Present the design, collect feedback and agree on the changes.', 0.6, 'review', 2, 'e'],
                ['Apply feedback & finalise', 'Make the agreed changes and polish the final version.', 0.8, 'work', 3, 'e'],
                ['Prepare & hand over the files', 'Export the final files and specs and share them with the people who will use them.', 0.5, 'deliver', 5, 'e'],
            ],
        ],
        'content' => [
            'label' => 'writing', 'rank' => 35,
            'keywords' => ['write' => 1, 'writing' => 1, 'written' => 1, 'article' => 1, 'blog' => 1, 'content' => 1,
                'copy' => 0.6, 'copywriting' => 1, 'documentation' => 1, 'document' => 0.6, 'manual' => 0.8,
                'guide' => 0.6, 'newsletter' => 1, 'caption' => 1, 'translate' => 1, 'translation' => 1,
                'proofread' => 1, 'policy' => 0.7, 'sop' => 1, 'procedure' => 0.6, 'handbook' => 1, 'script' => 0.4,
                'description' => 0.4, 'letter' => 0.7, 'story' => 0.5, 'press release' => 1.5],
            'steps' => [
                ['Research & outline', 'Collect the facts, sources and key messages for {task} and agree an outline.', 0.8, 'research', 1, 's'],
                ['Write the first draft', 'Write the full draft following the outline.', 2, 'work', 1, 'm'],
                ['Review & edit', 'Get feedback on the draft and tighten its structure, accuracy and tone.', 0.8, 'review', 2, 'm'],
                ['Add visuals & formatting', 'Add images, tables or links and format it for where it will be published.', 0.6, 'work', 5, 'm'],
                ['Final proofread & approval', 'Check spelling, facts and links and get the final approval.', 0.5, 'review', 4, 'e'],
                ['Publish & share', 'Publish it and share it with the intended readers.', 0.4, 'deliver', 3, 'e'],
            ],
        ],
        'development' => [
            'label' => 'software development', 'rank' => 40,
            'keywords' => ['develop' => 1, 'development' => 1, 'developer' => 1, 'build' => 0.8, 'implement' => 1,
                'implementation' => 1, 'code' => 1, 'coding' => 1, 'program' => 0.6, 'programming' => 1, 'feature' => 1,
                'api' => 1, 'backend' => 1, 'back-end' => 1, 'frontend' => 1, 'front-end' => 1, 'integration' => 0.8,
                'integrate' => 0.8, 'module' => 0.7, 'database' => 0.8, 'endpoint' => 1, 'software' => 0.8, 'app' => 0.5,
                'application' => 0.5, 'website' => 0.5, 'web' => 0.5, 'page' => 0.3, 'dashboard' => 0.5, 'system' => 0.4,
                'script' => 0.6, 'automation' => 0.7, 'automate' => 0.7, 'login' => 0.6, 'laravel' => 1, 'react' => 1,
                'php' => 1, 'javascript' => 1, 'mobile' => 0.4, 'plugin' => 0.7, 'crud' => 1, 'form' => 0.3,
                'component' => 0.6, 'refactor' => 1],
            'steps' => [
                ['Clarify requirements & acceptance criteria', 'Agree exactly what {task} must do, including edge cases and how it will be checked.', 0.7, 'plan', 1, 's'],
                ['Design the technical approach', 'Decide the data model, components and interfaces, and note anything that affects other parts of the system.', 0.8, 'plan', 4, 's'],
                ['Build the core functionality', 'Implement the main behaviour end to end.', 2.5, 'work', 1, 'm'],
                ['Handle edge cases & errors', 'Cover invalid input, empty states, permissions and failure paths.', 1, 'work', 6, 'm'],
                ['Write & run tests', 'Add automated tests where possible and test the feature by hand against the acceptance criteria.', 1, 'test', 2, 'm'],
                ['Code review & fixes', 'Have the change reviewed and resolve the comments.', 0.6, 'review', 3, 'e'],
                ['Deploy & verify', 'Release the change, check it works in the live environment and update any documentation.', 0.5, 'deliver', 5, 'e'],
            ],
        ],
        'bugfix' => [
            'label' => 'bug fix', 'rank' => 40,
            'keywords' => ['bug' => 1, 'fix' => 1, 'fixing' => 1, 'error' => 0.8, 'issue' => 0.6, 'crash' => 1,
                'broken' => 1, 'defect' => 1, 'problem' => 0.5, 'glitch' => 1, 'hotfix' => 1, 'troubleshoot' => 1,
                'debug' => 1, 'failing' => 0.6, 'not working' => 1.5, 'does not work' => 1.5],
            'steps' => [
                ['Reproduce the problem', 'Find the exact steps, data and environment where it happens, and note expected versus actual behaviour.', 0.8, 'research', 1, 's'],
                ['Find the root cause', 'Trace the problem to its cause and check what else it may affect.', 1.2, 'research', 2, 'm'],
                ['Implement the fix', 'Fix the cause, not just the symptom.', 1.2, 'work', 1, 'm'],
                ['Test the fix & check for side effects', 'Confirm the problem is gone and that related features still work.', 0.8, 'test', 3, 'm'],
                ['Review & release the fix', 'Have the fix reviewed, then release it.', 0.5, 'review', 4, 'e'],
                ['Confirm with the reporter & close', 'Let the person who reported it know, confirm it is solved for them and note how to prevent it.', 0.4, 'deliver', 5, 'e'],
            ],
        ],
        'production' => [
            'label' => 'production', 'rank' => 45,
            'keywords' => ['production' => 1, 'produce' => 0.6, 'manufacture' => 1, 'manufacturing' => 1, 'sewing' => 1,
                'stitching' => 1, 'cutting' => 0.6, 'garment' => 1, 'apparel' => 1, 'collection' => 0.6, 'bulk' => 0.8,
                'factory' => 1, 'sample' => 0.6, 'sampling' => 1, 'pattern' => 0.5, 'shipment' => 0.8, 'packing' => 0.8,
                'dyeing' => 1, 'printing' => 0.5, 'embroidery' => 1, 'knitting' => 1],
            'steps' => [
                ['Confirm specs & materials', 'Confirm the specs, sizes and quantities, and that all materials for {task} are available.', 0.6, 'plan', 1, 's'],
                ['Make & approve the sample', 'Produce a sample, check it against the specs and get approval.', 1, 'review', 2, 's'],
                ['Plan the production run', 'Book the capacity, set the line plan and the daily targets.', 0.5, 'plan', 5, 'm'],
                ['Bulk production', 'Run the production and track daily output against the plan.', 3, 'work', 1, 'm'],
                ['Quality inspection', 'Inspect the output, sort out defects and record the results.', 0.7, 'test', 3, 'e'],
                ['Pack & ship', 'Pack, label and hand over the finished goods for shipment.', 0.5, 'deliver', 4, 'e'],
            ],
        ],
        'testing' => [
            'label' => 'testing', 'rank' => 50,
            'keywords' => ['test' => 1, 'testing' => 1, 'qa' => 1, 'quality' => 0.6, 'verify' => 0.6,
                'verification' => 0.7, 'validate' => 0.6, 'validation' => 0.7, 'uat' => 1, 'regression' => 1,
                'quality assurance' => 1.5, 'user acceptance' => 1.5, 'test case' => 1.5],
            'steps' => [
                ['Define the test scope & cases', 'List what {task} covers and write the test cases, including edge cases.', 0.8, 'plan', 1, 's'],
                ['Prepare the test environment & data', 'Set up the accounts, data and devices the tests need.', 0.6, 'research', 4, 's'],
                ['Run the tests', 'Work through every test case and record the results.', 2, 'work', 1, 'm'],
                ['Log & triage defects', 'Record each problem found with steps to reproduce it, and agree priorities with the team.', 0.7, 'work', 2, 'm'],
                ['Retest the fixes', 'Check that the reported problems are fixed and nothing else broke.', 0.7, 'test', 5, 'e'],
                ['Write the test summary & sign off', 'Summarise what was tested, what passed and the open risks, and get sign-off.', 0.4, 'deliver', 3, 'e'],
            ],
        ],
        'deployment' => [
            'label' => 'setup & deployment', 'rank' => 60,
            'keywords' => ['deploy' => 1, 'deployment' => 1, 'release' => 0.8, 'install' => 1, 'installation' => 1,
                'setup' => 1, 'configure' => 1, 'configuration' => 1, 'migrate' => 0.8, 'migration' => 0.8,
                'upgrade' => 1, 'server' => 1, 'hosting' => 1, 'domain' => 0.6, 'rollout' => 1, 'infrastructure' => 1,
                'network' => 0.8, 'backup' => 0.6, 'ssl' => 1, 'printer' => 0.6, 'computer' => 0.5, 'laptop' => 0.6,
                'hardware' => 0.8, 'cctv' => 1, 'wifi' => 1, 'vpn' => 1, 'firewall' => 1, 'router' => 1, 'erp' => 0.6,
                'set up' => 1, 'roll out' => 1, 'go live' => 1.5],
            'steps' => [
                ['Check requirements & prepare', 'Confirm versions, access, licences and dependencies, and take a backup before changing anything.', 0.7, 'plan', 1, 's'],
                ['Install & configure in a test setup', 'Set up {task} somewhere safe first and note the settings used.', 1.2, 'work', 3, 'm'],
                ['Verify the test setup', 'Check that everything works as expected before going live.', 0.6, 'test', 4, 'm'],
                ['Roll out to production', 'Apply the change to the live environment, following the noted steps.', 1.2, 'work', 1, 'm'],
                ['Post-rollout checks', 'Check that the live system works, watch for errors and keep a way back ready.', 0.6, 'test', 2, 'e'],
                ['Document & hand over', 'Record the final configuration and how to maintain it, and tell the users.', 0.5, 'deliver', 5, 'e'],
            ],
        ],
        'marketing' => [
            'label' => 'marketing', 'rank' => 70,
            'keywords' => ['marketing' => 1, 'campaign' => 1, 'promotion' => 1, 'promote' => 1, 'promo' => 1, 'ads' => 1,
                'advert' => 1, 'advertising' => 1, 'advertisement' => 1, 'social' => 0.6, 'facebook' => 1,
                'instagram' => 1, 'tiktok' => 1, 'linkedin' => 1, 'youtube' => 0.8, 'seo' => 1, 'influencer' => 1,
                'brand' => 0.4, 'awareness' => 0.6, 'leads' => 0.8, 'sales' => 0.5, 'discount' => 0.7, 'launch' => 0.5,
                'audience' => 0.6, 'engagement' => 0.6, 'social media' => 1.5, 'lead generation' => 1.5],
            'steps' => [
                ['Define audience, goals & KPIs', 'Decide who {task} targets, what it should achieve and how success will be measured.', 0.7, 'plan', 1, 's'],
                ['Plan channels, budget & calendar', 'Choose the channels, split the budget and set the publishing dates.', 0.7, 'plan', 3, 's'],
                ['Create the campaign assets', 'Produce the copy, visuals and landing pages the campaign needs.', 2, 'work', 1, 'm'],
                ['Review & approve the assets', 'Check the assets for brand, accuracy and offers, and get approval.', 0.5, 'review', 4, 'm'],
                ['Launch the campaign', 'Publish or schedule everything and check that the tracking links work.', 0.5, 'work', 2, 'm'],
                ['Monitor & optimise', 'Watch the results daily and adjust budget, targeting or content.', 1.2, 'work', 6, 'e'],
                ['Report the results', 'Compare the results with the KPIs and note lessons for next time.', 0.4, 'deliver', 5, 'e'],
            ],
        ],
        'event' => [
            'label' => 'event / meeting', 'rank' => 70,
            'keywords' => ['event' => 1, 'meeting' => 1, 'meetup' => 1, 'workshop' => 1, 'conference' => 1,
                'seminar' => 1, 'training' => 0.7, 'webinar' => 1, 'party' => 1, 'celebration' => 1, 'ceremony' => 1,
                'session' => 0.6, 'offsite' => 1, 'visit' => 0.6, 'tour' => 0.6, 'exhibition' => 1, 'fair' => 0.6,
                'presentation' => 0.6, 'demo' => 0.5, 'kickoff' => 1, 'gathering' => 1, 'kick-off' => 1, 'town hall' => 1.5],
            'steps' => [
                ['Set the agenda, date & attendees', 'Decide the purpose, programme, date and who should attend {task}.', 0.7, 'plan', 1, 's'],
                ['Book the venue & logistics', 'Reserve the room or online meeting, equipment, catering and transport as needed.', 0.8, 'work', 3, 's'],
                ['Send invitations & confirm attendance', 'Invite everyone with the agenda and track who confirms.', 0.5, 'work', 2, 'm'],
                ['Prepare the materials', 'Prepare the slides, handouts, demos or anything the presenters need.', 1, 'work', 4, 'm'],
                ['Final check & run-through', 'Confirm the bookings, test the equipment and walk through the programme.', 0.4, 'review', 6, 'e'],
                ['Hold the session', 'Run it and keep it on schedule.', 0.5, 'work', 1, 'e'],
                ['Follow up', 'Share the notes, decisions and action items, and collect feedback.', 0.4, 'deliver', 5, 'e'],
            ],
        ],
        'support' => [
            'label' => 'customer request', 'rank' => 75,
            'keywords' => ['customer' => 0.6, 'client' => 0.6, 'complaint' => 1, 'ticket' => 0.8, 'support' => 0.8,
                'enquiry' => 1, 'inquiry' => 1, 'request' => 0.4, 'refund' => 1, 'follow up' => 0.8, 'follow-up' => 0.8],
            'steps' => [
                ['Understand the request', 'Read {task} carefully and confirm the details with the customer if anything is unclear.', 0.5, 'research', 1, 's'],
                ['Investigate & find a solution', 'Check the history, ask the right colleagues and work out the answer or fix.', 1.5, 'work', 1, 'm'],
                ['Respond to the customer', 'Send a clear answer or solution and agree any next steps.', 0.5, 'work', 2, 'm'],
                ['Follow up & close', 'Check the customer is satisfied, record the outcome and close the request.', 0.5, 'deliver', 3, 'e'],
            ],
        ],
        'report' => [
            'label' => 'reporting', 'rank' => 80,
            'keywords' => ['report' => 1, 'reporting' => 1, 'summary' => 0.7, 'kpi' => 1, 'kpis' => 1, 'metrics' => 0.8,
                'statement' => 0.6, 'monthly' => 0.4, 'weekly' => 0.4, 'quarterly' => 0.6, 'annual' => 0.5, 'yearly' => 0.5,
                'deck' => 0.8, 'slides' => 0.8, 'spreadsheet' => 0.6, 'excel' => 0.6, 'figures' => 0.6, 'data' => 0.4,
                'presentation' => 0.4],
            'steps' => [
                ['Collect the data', 'Gather the figures and inputs for {task} from every source.', 1, 'research', 1, 's'],
                ['Check & clean the data', 'Verify the totals, fix errors and fill gaps so the numbers can be trusted.', 0.7, 'test', 4, 'm'],
                ['Build the report', 'Analyse the numbers and put together the tables, charts and commentary.', 1.8, 'work', 1, 'm'],
                ['Review with the stakeholder', 'Walk through the draft with its owner and correct anything unclear.', 0.5, 'review', 2, 'e'],
                ['Finalise & distribute', 'Apply the corrections and send the final version to its readers.', 0.4, 'deliver', 3, 'e'],
            ],
        ],
        'finance' => [
            'label' => 'finance', 'rank' => 80,
            'keywords' => ['budget' => 1, 'budgeting' => 1, 'invoice' => 1, 'payment' => 1, 'payroll' => 1,
                'accounting' => 1, 'accounts' => 0.6, 'expense' => 1, 'tax' => 1, 'vat' => 1, 'salary' => 1,
                'salaries' => 1, 'audit' => 0.8, 'reconcile' => 1, 'reconciliation' => 1, 'finance' => 1, 'financial' => 1,
                'billing' => 1, 'cost' => 0.6, 'costing' => 1, 'ledger' => 1, 'bank' => 0.6, 'cash' => 0.6,
                'cash flow' => 1.5],
            'steps' => [
                ['Collect documents & figures', 'Gather the invoices, statements and figures {task} needs.', 0.8, 'research', 1, 's'],
                ['Verify & reconcile', 'Check the figures against the records and resolve any differences.', 1.2, 'test', 2, 'm'],
                ['Prepare the calculation or statement', 'Prepare the numbers, entries or payment list.', 1.5, 'work', 1, 'm'],
                ['Review & approve', 'Have the figures checked and approved by the person responsible.', 0.5, 'review', 3, 'e'],
                ['Submit, pay & file', 'Submit or pay as required and file the records for later reference.', 0.4, 'deliver', 4, 'e'],
            ],
        ],
        'maintenance' => [
            'label' => 'maintenance', 'rank' => 85,
            'keywords' => ['maintenance' => 1, 'maintain' => 1, 'clean' => 1, 'cleaning' => 1, 'cleanup' => 1,
                'organise' => 0.8, 'organize' => 0.8, 'arrange' => 0.5, 'tidy' => 1, 'repair' => 1, 'service' => 0.5,
                'servicing' => 1, 'inspect' => 0.6, 'inspection' => 0.6, 'renovation' => 1, 'renovate' => 1,
                'replace' => 0.6, 'archive' => 0.7, 'housekeeping' => 1, 'clean up' => 1],
            'steps' => [
                ['Survey what needs doing', 'Inspect the current state and list everything {task} must cover.', 0.6, 'research', 1, 's'],
                ['Plan & gather tools and materials', 'Schedule the work, arrange access and collect the tools, parts or materials.', 0.6, 'plan', 3, 's'],
                ['Carry out the work', 'Do the maintenance, repair or clean-up as planned.', 2, 'work', 1, 'm'],
                ['Check the result', 'Test or inspect that everything works and nothing was missed.', 0.5, 'test', 2, 'e'],
                ['Record & report', 'Note what was done, the parts used and any follow-up needed, and tell the people affected.', 0.4, 'deliver', 4, 'e'],
            ],
        ],
        'onboarding' => [
            'label' => 'onboarding', 'rank' => 90,
            'keywords' => ['onboarding' => 1, 'onboard' => 1, 'induction' => 1, 'orientation' => 1, 'welcome' => 0.5,
                'new joiner' => 1.5, 'new employee' => 1.5, 'new hire' => 1.5, 'first day' => 1],
            'steps' => [
                ['Prepare accounts, equipment & access', 'Set up the email, system accounts, desk and devices before day one.', 0.8, 'plan', 1, 's'],
                ['Plan the first-week schedule', 'Plan the introductions, trainings and first tasks.', 0.5, 'plan', 3, 's'],
                ['Welcome & introduce the team', 'Introduce the team, the key contacts and how the company works.', 0.5, 'work', 2, 'm'],
                ['Train on tools & processes', 'Walk through the tools, processes and policies the role needs.', 1.5, 'work', 1, 'm'],
                ['Assign a first task & a buddy', 'Give a small first task, with a buddy to ask questions.', 0.8, 'work', 5, 'm'],
                ['Check in & collect feedback', 'Review progress, answer questions and agree the next goals.', 0.4, 'review', 4, 'e'],
            ],
        ],

        // When nothing points at a kind of work
        'general' => [
            'label' => 'general plan', 'rank' => 50, 'keywords' => [],
            'steps' => [
                ['Clarify the goal & requirements', 'Confirm what {task} must deliver, for whom and by when, and agree what “done” looks like.', 0.7, 'plan', 1, 's'],
                ['Plan the approach', 'Break the work into steps, list what is needed (people, tools, information) and note any risks.', 0.7, 'plan', 4, 's'],
                ['Gather materials & information', 'Collect the inputs, access and resources the work depends on, so nothing blocks it later.', 0.8, 'research', 6, 's'],
                ['Do the main work', 'Carry out the core of {task}, following the plan.', 2.5, 'work', 1, 'm'],
                ['Review & check quality', 'Check the result against the requirements and collect feedback from the people involved.', 0.8, 'review', 2, 'e'],
                ['Fix issues & finalise', 'Apply the feedback, fix what was found and complete the final version.', 0.8, 'work', 5, 'e'],
                ['Deliver & report back', 'Hand over the result, share it with the people who need it and close the task.', 0.5, 'deliver', 3, 'e'],
            ],
        ],
        // The alternative to it: a first version early, then build on the feedback
        'iterative' => [
            'label' => 'step-by-step plan with early feedback', 'rank' => 50, 'keywords' => [],
            'steps' => [
                ['Kick off & agree expectations', 'Agree with the requester what {task} should deliver and how progress will be shared.', 0.5, 'plan', 1, 's'],
                ['Draft a first version', 'Produce a quick first version to test the direction early.', 1.2, 'work', 1, 'm'],
                ['Get early feedback', 'Show the first version to the requester and note what to change.', 0.4, 'review', 3, 'm'],
                ['Complete the work', 'Finish the full version, building on the feedback.', 1.8, 'work', 2, 'm'],
                ['Final check', 'Check the result against the expectations agreed at the start.', 0.5, 'review', 4, 'e'],
                ['Hand over & close', 'Deliver the result and note anything still open.', 0.4, 'deliver', 5, 'e'],
            ],
        ],
    ];

    /** Steps a note can ask to add ("add a review step"), by a word in it: [words, step] */
    private const EXTRAS = [
        [['review', 'approval', 'approve', 'feedback', 'sign'], ['Review & approval', 'Have someone else check the result and agree the final changes.', 0.5, 'review', 0, 'e']],
        [['test', 'testing', 'qa', 'quality'], ['Testing', 'Test the result against the requirements and fix what is found.', 0.8, 'test', 0, 'm']],
        [['documentation', 'document', 'docs', 'manual'], ['Write the documentation', 'Write down how it works and how to use and maintain it.', 0.6, 'deliver', 0, 'e']],
        [['meeting', 'kickoff', 'kick'], ['Kick-off meeting', 'Meet the people involved to agree goals, roles and dates.', 0.3, 'plan', 0, 's']],
        [['research', 'investigation'], ['Research', 'Look into the background, options and examples before starting.', 0.8, 'research', 0, 's']],
        [['plan', 'planning'], ['Plan the work', 'Break the work down, estimate it and agree the order.', 0.6, 'plan', 0, 's']],
        [['deploy', 'deployment', 'release', 'launch', 'live'], ['Release & go live', 'Put the result live and check that it works.', 0.5, 'deliver', 0, 'e']],
        [['training', 'train'], ['Train the users', 'Show the people who will use the result how it works.', 0.6, 'deliver', 0, 'e']],
        [['buffer', 'contingency', 'slack'], ['Buffer for delays', 'Spare time to absorb delays or late changes.', 0.6, 'work', 0, 'e']],
    ];

    /**
     * How strongly some weighted texts point at each kind of work, best first, keeping only those that
     * reach MIN_SCORE. A word counts once per text; a misspelt one (one letter off) counts less.
     *
     * @param  list<array{0: string, 1: float}>  $sources  [text, weight]
     * @return array{scores: array<string, float>, readAs: array<string, array{0: string, 1: string}>}
     *         readAs: misspelt word → [the keyword it was read as, its type]
     */
    public static function rank(array $sources): array
    {
        [$byStem, $phrases, $raw] = self::index();
        $scores = [];
        $readAs = [];

        foreach ($sources as [$text, $weight]) {
            $text = mb_strtolower(trim((string) $text));
            if ($text === '' || $weight <= 0) {
                continue;
            }

            $hits = []; // type => [keyword => score]
            foreach (Text::words($text) as $word) {
                if (Text::isStopword($word)) {
                    continue;
                }
                $stem = Text::stem($word);
                if (isset($byStem[$stem])) {
                    foreach ($byStem[$stem] as $type => $score) {
                        $hits[$type][$stem] = $score;
                    }

                    continue;
                }
                if (! preg_match('/^[a-z]{6,}$/', $word)) {
                    continue;
                }
                foreach ($raw as $keyword => $types) {
                    if (Text::nearlySame($word, $keyword)) {
                        foreach ($types as $type => $score) {
                            $hits[$type][$keyword] = max($hits[$type][$keyword] ?? 0, $score * self::FUZZY);
                            $readAs[$word] = [$keyword, $type];
                        }
                    }
                }
            }
            foreach ($phrases as [$pattern, $type, $score]) {
                if (preg_match($pattern, $text)) {
                    $hits[$type][$pattern] = $score;
                }
            }

            foreach ($hits as $type => $keywords) {
                $scores[$type] = ($scores[$type] ?? 0) + $weight * array_sum($keywords);
            }
        }

        $scores = array_filter($scores, fn (float $score) => $score >= self::MIN_SCORE);
        arsort($scores);

        return ['scores' => $scores, 'readAs' => $readAs];
    }

    /** "planning + design" */
    public static function labels(array $types): string
    {
        return implode(' + ', array_map(fn (string $type) => self::TYPES[$type]['label'], $types));
    }

    /**
     * One kind of work's plan for the task called `$taskName`.
     *
     * @return list<array{name: string, description: string, weight: float, kind: string, priority: int, phase: string}>
     */
    public static function steps(string $type, string $taskName): array
    {
        return array_map(fn (array $step) => self::step($step, $taskName), self::TYPES[$type]['steps']);
    }

    /** Kinds of work in the order it usually happens: planning before design, building before testing */
    public static function inOrder(array $types): array
    {
        usort($types, fn (string $a, string $b) => self::TYPES[$a]['rank'] <=> self::TYPES[$b]['rank']);

        return $types;
    }

    /**
     * Several kinds of work as one plan, in the order the work usually happens: the first one's
     * opening steps, everyone's middle steps and the last one's closing steps, without near-repeats.
     * Each keeps its most important steps in a short plan: priorities become each one's own 1st,
     * 2nd, 3rd … step, so trimming takes from all of them in turn.
     */
    public static function combine(array $types, string $taskName): array
    {
        $types = self::inOrder($types);
        $last = count($types) - 1;
        $plan = [];

        foreach ($types as $i => $type) {
            $kept = [];
            foreach (self::steps($type, $taskName) as $step) {
                if (($step['phase'] === 's' && $i > 0) || ($step['phase'] === 'e' && $i < $last)) {
                    continue;
                }
                foreach ($plan as $earlier) {
                    if (Text::similarity($earlier['name'], $step['name']) >= 0.6) {
                        continue 2;
                    }
                }
                $kept[] = $step;
            }

            $byPriority = $kept;
            usort($byPriority, fn (array $a, array $b) => $a['priority'] <=> $b['priority']);
            $rank = array_flip(array_column($byPriority, 'name'));
            foreach ($kept as $step) {
                $plan[] = ['priority' => $rank[$step['name']] + 1] + $step;
            }
        }

        return $plan;
    }

    /**
     * A step a note asked to add ("testing", "a review", "client sign-off"): a ready-made one when a
     * word matches, else one named after the phrase. `canonical` says which.
     *
     * @return array{name: string, description: string, weight: float, kind: string, priority: int, phase: string, canonical: bool}
     */
    public static function extraStep(string $phrase): array
    {
        $stems = Text::stems($phrase);
        foreach (self::EXTRAS as [$words, $step]) {
            // A one- or two-word phrase only, so "client sign-off meeting notes" stays the user's own step
            if (count($stems) <= 2 && array_intersect($stems, array_map([Text::class, 'stem'], $words))) {
                return self::step($step, '') + ['canonical' => true];
            }
        }

        $kind = Text::kindOf($phrase) ?? 'work';

        return [
            'name' => mb_strtoupper(mb_substr($phrase, 0, 1)).mb_substr($phrase, 1),
            'description' => '',
            'weight' => in_array($kind, ['review', 'deliver'], true) ? 0.5 : 1.0,
            'kind' => $kind,
            'priority' => 0,
            'phase' => match ($kind) {
                'plan', 'research' => 's',
                'review', 'deliver' => 'e',
                default => 'm',
            },
            'canonical' => false,
        ];
    }

    private static function step(array $step, string $taskName): array
    {
        return [
            'name' => $step[0],
            'description' => str_replace('{task}', '“'.$taskName.'”', $step[1]),
            'weight' => (float) $step[2],
            'kind' => $step[3],
            'priority' => (int) $step[4],
            'phase' => $step[5],
        ];
    }

    /** [stem => [type => score]], phrase patterns, and the longer keywords as written (for typo matching) */
    private static function index(): array
    {
        static $index = null;
        if ($index !== null) {
            return $index;
        }

        $byStem = [];
        $phrases = [];
        $raw = [];
        foreach (self::TYPES as $type => $definition) {
            foreach ($definition['keywords'] as $keyword => $score) {
                $keyword = (string) $keyword;
                if (preg_match('/[\s-]/', $keyword)) {
                    $words = array_map(fn (string $w) => preg_quote($w, '/'), preg_split('/[\s-]+/', $keyword));
                    $phrases[] = ['/\b'.implode('[\s-]*', $words).'\b/u', $type, $score];

                    continue;
                }
                $stem = Text::stem($keyword);
                $byStem[$stem][$type] = max($byStem[$stem][$type] ?? 0, $score);
                if (strlen($keyword) >= 6) {
                    $raw[$keyword][$type] = $score;
                }
            }
        }

        return $index = [$byStem, $phrases, $raw];
    }
}
