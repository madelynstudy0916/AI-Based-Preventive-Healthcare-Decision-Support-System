@extends('layouts.experience')

@section('title', 'About Developers')
@section('description', 'Meet the developers behind CarePulse and explore their individual project responsibilities and contributions.')
@section('body-class', 'carepulse-admin about-developers')
@section('authenticated-navigation', 'true')

@section('navigation')
    <x-admin-navigation />
@endsection

@section('content')
    @php
        // Contribution ownership follows the confirmed project brief, not commit authorship.
        $developers = [
            'yap' => [
                'name' => 'Yap Ern Tong',
                'initials' => 'YET',
                'portrait' => 'images/developers/yap-ern-tong.png',
                'project' => 'Health Risk Prediction and Monitoring System',
                'introduction' => 'Responsible for the health data, risk prediction, monitoring and reporting functions within CarePulse.',
                'contributions' => [
                    [
                        'title' => 'User Health Management',
                        'icon' => 'records',
                        'items' => [
                            'Health data collection and validation.',
                            'Storage and maintenance of health records.',
                            'Historical health record tracking.',
                            'Preparation of relevant inputs for risk assessment.',
                        ],
                    ],
                    [
                        'title' => 'AI Prediction and Advisory',
                        'icon' => 'shield',
                        'items' => [
                            'Dataset preparation and preprocessing.',
                            'Supervised model training, comparison and evaluation.',
                            'Integration and presentation of assessment outputs.',
                            'Result limitations and basic preventive guidance.',
                        ],
                    ],
                    [
                        'title' => 'Monitoring and Visualisation',
                        'icon' => 'chart',
                        'items' => [
                            'Dashboards presenting health indicators and assessment results.',
                            'Historical assessment views.',
                            'Health indicator trends and assessment score histories.',
                        ],
                    ],
                    [
                        'title' => 'Reporting and Follow-Up',
                        'icon' => 'book',
                        'items' => [
                            'Downloadable reports summarising health indicators and assessment results.',
                            'Health update reminders and notifications.',
                            'Alerts and follow-up support within the implemented assessment workflow.',
                        ],
                    ],
                ],
                'scope' => 'Assessment scores are prototype classification outputs. Alert behaviour depends on the assessment workflow; it is not a universal alert for every model or result.',
            ],
            'lee' => [
                'name' => 'Lee Wei Quan',
                'initials' => 'LWQ',
                'portrait' => 'images/developers/lee-wei-quan.jpeg',
                'project' => 'Personalized Health Recommendation and Education System',
                'introduction' => 'Responsible for translating health information and risk results into personalised recommendations and accessible health education within CarePulse.',
                'contributions' => [
                    [
                        'title' => 'Personalised Recommendations',
                        'icon' => 'heart',
                        'items' => [
                            'Recommendation logic using relevant health information and supported prediction results.',
                            'Diet and physical activity guidance within the project scope.',
                            'Presentation of personalised recommendation content.',
                        ],
                    ],
                    [
                        'title' => 'Health Education',
                        'icon' => 'book',
                        'items' => [
                            'Educational content browsing and presentation.',
                            'Organisation of health education topics and categories.',
                            'Support for relevant educational content discovery.',
                        ],
                    ],
                    [
                        'title' => 'Recommendation and Education Content Management',
                        'icon' => 'records',
                        'items' => [
                            'Responsibility for recommendation content and rules within the project scope.',
                            'Management of educational articles, category fields and publication status.',
                        ],
                    ],
                    [
                        'title' => 'Account and Administration Support',
                        'icon' => 'users',
                        'items' => [
                            'Authentication and account-related functions within the confirmed project responsibility.',
                            'Administrative support for recommendation and education modules and shared integration.',
                        ],
                    ],
                ],
                'scope' => 'Recommendation rules are defined in project seed data. Educational article management is implemented in the admin interface; a recommendation-rule editor has not been verified.',
            ],
        ];
    @endphp

    <div class="developers-page" data-developer-profiles>
        <div class="page-header developers-heading">
            <p class="eyebrow">The people behind CarePulse</p>
            <h1>About Developers</h1>
            <p>Explore the individual responsibilities and contributions behind the AI-Based Preventive Healthcare Decision Support System.</p>
        </div>

        <div class="developers-tabs" role="tablist" aria-label="Choose a developer" aria-orientation="horizontal">
            @foreach ($developers as $key => $developer)
                <button type="button" class="secondary developer-tab" role="tab" id="developer-{{ $key }}-tab" aria-controls="developer-{{ $key }}-panel" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}" data-developer-tab>
                    <span class="developer-tab-initials" aria-hidden="true">{{ $developer['initials'] }}</span>
                    <span class="developer-tab-copy">
                        <span class="developer-tab-name">{{ $developer['name'] }}</span>
                        <span class="developer-tab-status" data-developer-tab-status aria-hidden="true">{{ $loop->first ? 'Viewing profile' : 'View contributions' }}</span>
                    </span>
                    <span class="developer-tab-check" aria-hidden="true">✓</span>
                </button>
            @endforeach
        </div>
        <p class="developers-tab-help">Select a developer to explore their contribution. Keyboard: use the left and right arrow keys, or Home and End.</p>
        <noscript><p class="notice">Profile switching requires JavaScript. Yap Ern Tong’s profile is shown by default.</p></noscript>

        <div class="developers-panels">
            @foreach ($developers as $key => $developer)
                <section class="developer-panel" role="tabpanel" id="developer-{{ $key }}-panel" aria-labelledby="developer-{{ $key }}-tab" tabindex="0" data-developer-panel @if (! $loop->first) hidden inert @endif>
                    <div class="developer-layout">
                        <figure class="developer-identity">
                            <div class="developer-portrait" data-developer-portrait>
                                @if (is_file(public_path($developer['portrait'])))
                                    <img src="{{ asset($developer['portrait']) }}" alt="Portrait of {{ $developer['name'] }}" width="640" height="800" decoding="async" data-developer-portrait-image>
                                @endif
                                <div class="developer-portrait-fallback" role="img" aria-label="Portrait of {{ $developer['name'] }} not available" data-developer-portrait-fallback @if (is_file(public_path($developer['portrait']))) hidden @endif>
                                    <span aria-hidden="true">{{ $developer['initials'] }}</span>
                                    <span aria-hidden="true">Portrait not available</span>
                                </div>
                            </div>
                            <figcaption>
                                <strong>{{ $developer['name'] }}</strong>
                                <span class="developer-project-label">Individual project</span>
                                <p>{{ $developer['project'] }}</p>
                            </figcaption>
                        </figure>

                        <div class="developer-content">
                            <div class="developer-introduction">
                                <p class="developer-greeting">Hello, I’m</p>
                                <h2>{{ $developer['name'] }}</h2>
                                <p>{{ $developer['introduction'] }}</p>
                            </div>
                            <div class="developer-contributions">
                                @foreach ($developer['contributions'] as $contribution)
                                    <article class="developer-contribution">
                                        <div class="developer-contribution-heading">
                                            <span class="developer-contribution-icon"><x-icon :name="$contribution['icon']" size="22" /></span>
                                            <h3>{{ $contribution['title'] }}</h3>
                                        </div>
                                        <ul>
                                            @foreach ($contribution['items'] as $item)
                                                <li>{{ $item }}</li>
                                            @endforeach
                                        </ul>
                                    </article>
                                @endforeach
                            </div>
                            <p class="developer-scope-note"><strong>Implementation scope.</strong> {{ $developer['scope'] }}</p>
                        </div>
                    </div>
                </section>
            @endforeach
        </div>

        <section class="developers-integration" aria-labelledby="developers-integration-heading">
            <p class="eyebrow">One integrated project</p>
            <h2 id="developers-integration-heading">How our contributions connect</h2>
            <p>Yap Ern Tong’s modules manage health records and produce estimated risk results. Lee Wei Quan’s modules use relevant health information and supported prediction results to support personalised recommendations and health education. Together, these contributions form the integrated CarePulse system.</p>
            <p class="developers-project-note">CarePulse is an undergraduate preventive healthcare decision-support prototype. Its outputs support health awareness and do not provide a medical diagnosis.</p>
        </section>
    </div>
@endsection
