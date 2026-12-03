@extends('layouts.experience')

@section('title', 'Personalised Recommendation Methodology | CarePulse')
@section('body-class', 'carepulse-admin-research')
@section('authenticated-navigation', 'true')
@section('description', 'System-focused explanation of CarePulse recommendation rules and a synthetic, read-only rule explorer.')

@section('navigation')
    <x-admin-navigation />
@endsection

@section('content')
<article class="experience-container recommendation-methodology" aria-labelledby="methodology-title" id="top">
    <nav class="methodology-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}">Admin</a><span aria-hidden="true">›</span>
        <a href="{{ route('about') }}">About CarePulse</a><span aria-hidden="true">›</span>
        <span aria-current="page">Recommendation Methodology</span>
    </nav>

    <header class="methodology-hero">
        <div class="methodology-hero-copy">
            <p class="methodology-chip"><span aria-hidden="true">✧</span> Recommendation methodology</p>
            <h1 id="methodology-title">Every recommendation<br>has <em>a reason.</em></h1>
            <p>Explore how CarePulse uses explicit rules, saved risk-assessment results and personal preferences to select preventive guidance — and see each decision step.</p>
            <a class="methodology-cta" href="#live-demo">Explore the rule explorer <span aria-hidden="true">↗</span></a>
        </div>
        <div class="methodology-hero-flow" aria-label="Recommendation process overview">
            <div class="methodology-hero-step"><span class="methodology-icon" aria-hidden="true">♡</span><span><strong>Health profile &amp; preferences</strong><small>Inputs from saved user information</small></span><b aria-hidden="true">✓</b></div>
            <div class="methodology-hero-step"><span class="methodology-icon" aria-hidden="true">∧</span><span><strong>Evaluate active IF–THEN rules</strong><small>Compare conditions with available inputs</small></span><b aria-hidden="true">✓</b></div>
            <div class="methodology-hero-step"><span class="methodology-icon" aria-hidden="true">≋</span><span><strong>Resolve redundant matches</strong><small>Apply ordering &amp; specificity logic</small></span><b aria-hidden="true">✓</b></div>
            <div class="methodology-hero-step"><span class="methodology-icon methodology-icon-blue" aria-hidden="true">✓</span><span><strong>Selected guidance rules</strong><small>Traceable results, not model probabilities</small></span><b aria-hidden="true">✓</b></div>
        </div>
    </header>

    <div class="methodology-stat-grid" aria-label="Current recommendation data counts">
        <div><strong>{{ $counts['active'] }}</strong><span>Active recommendation rules</span><small>of {{ $counts['total'] }} rules in the database</small></div>
        <div><strong>{{ $counts['categories']->count() }}</strong><span>Recommendation categories</span><small>Nutrition, activity &amp; more</small></div>
        <div><strong>{{ $counts['fallback'] }}</strong><span>General fallback rules</span><small>Active rules with no conditions</small></div>
    </div>

    <div class="methodology-content-grid">
        <aside class="methodology-sidebar" aria-label="Explore this page">
            <p>Explore this page</p>
            <nav>
                <a href="#how-it-works" class="is-current"><span></span>How it works</a>
                <a href="#live-demo"><span></span>Live rule explorer</a>
                <a href="#calculation-logic"><span></span>Calculation logic</a>
                <a href="#rule-library"><span></span>Rule library</a>
                <a href="#method-comparison"><span></span>Method comparison</a>
                <a href="#evidence-limits"><span></span>Evidence &amp; limits</a>
            </nav>
            <div class="methodology-sidebar-note">Read-only visualisation. No user health records, database access or backend changes.</div>
        </aside>

        <div class="methodology-sections">
            <section class="methodology-panel" id="how-it-works" aria-labelledby="overview-title">
                <div class="methodology-section-heading"><div><p class="eyebrow">01 / SYSTEM OVERVIEW</p><h2 id="overview-title">How CarePulse makes a selection</h2></div><span class="methodology-header-tag">Knowledge-based reasoning</span></div>
                <p class="methodology-section-intro">A recommendation is selected when available inputs satisfy a predefined rule. The recommendation component does not train a second predictive model.</p>
                <ol class="methodology-overview-steps">
                    <li><b>Step 01</b><strong>Read the inputs</strong><span>Use an authorised prediction result, feature snapshot and saved user preferences.</span></li>
                    <li><b>Step 02</b><strong>Evaluate conditions</strong><span>Check equality, allowed values, dietary constraints and numeric comparisons.</span></li>
                    <li><b>Step 03</b><strong>Reduce overlap</strong><span>Order matches by priority and suppress certain general or dominated rules.</span></li>
                    <li><b>Step 04</b><strong>Preserve the result</strong><span>Save selected rule outputs with an explanation and input/rule fingerprints.</span></li>
                </ol>
                <p class="methodology-explainer"><strong>Three separate components:</strong> diabetes prediction uses an authorised Random Forest result when available, with logistic regression as fallback; personalised preventive guidance applies predefined rules to the saved prediction and user preferences; educational articles are discovered separately by matching saved preferences with article metadata. Article discovery does not select or change preventive guidance rules.</p>
            </section>

            <section class="methodology-demo-panel" id="live-demo" aria-labelledby="demo-title">
                <header class="methodology-demo-banner">
                    <div><p class="eyebrow">02 / INTERACTIVE RULE EXPLORER</p><h2 id="demo-title">Change the input. Trace the decision.</h2><p>Try synthetic values to see matching, suppression and final selection — using the {{ $counts['active'] }} active rule definitions.</p></div>
                    <span class="methodology-demo-badge"><i aria-hidden="true"></i> Synthetic inputs only</span>
                </header>
                <div class="methodology-demo-layout">
                    <form class="methodology-demo-form" method="GET" action="{{ route('research.recommendation-methodology') }}" aria-describedby="synthetic-help">
                        <h3>Example health profile</h3><p id="synthetic-help" class="methodology-caption">Editable test values, never real patient data.</p>
                        <label class="methodology-activity-control"><span>Weekly activity minutes</span><div class="methodology-range-row"><input type="range" min="0" max="10000" step="1" value="{{ (int) $inputs['features']['ActivityMinutes'] }}" data-activity-range aria-label="Weekly activity minutes slider"><input type="number" name="features[ActivityMinutes]" min="0" max="10000" step="1" value="{{ $inputs['features']['ActivityMinutes'] }}" data-activity-number aria-label="Weekly activity minutes"></div></label>
                        <div class="methodology-activity-shortcuts" aria-label="Activity minute examples"><button type="button" data-activity-shortcut="0">0 min</button><button type="button" data-activity-shortcut="90">90 min</button><button type="button" data-activity-shortcut="150">150 min</button></div>
                        <div class="methodology-fields">
                            <label>Saved predicted outcome<select name="predicted_outcome"><option value="0" @selected((int) $inputs['predicted_outcome'] === 0)>0 · Class 0</option><option value="1" @selected((int) $inputs['predicted_outcome'] === 1)>1 · Class 1</option></select></label>
                            <label>Health goal<select name="health_goal">@foreach ($goalOptions as $value => $label)<option value="{{ $value }}" @selected($inputs['health_goal'] === $value)>{{ $label }}</option>@endforeach</select></label>
                            <label>Preferred movement<select name="movement_interest">@foreach ($movementOptions as $value => $label)<option value="{{ $value }}" @selected($inputs['movement_interest'] === $value)>{{ $label }}</option>@endforeach</select></label>
                            <label>Exercise ability<select name="exercise_ability">@foreach ($abilityOptions as $value => $label)<option value="{{ $value }}" @selected($inputs['exercise_ability'] === $value)>{{ $label }}</option>@endforeach</select></label>
                            <label>Food pattern<select name="food_pattern">@foreach ($foodOptions as $value => $label)<option value="{{ $value }}" @selected($inputs['food_pattern'] === $value)>{{ $label }}</option>@endforeach</select></label>
                            <fieldset class="methodology-restrictions"><legend>Dietary restrictions</legend>@foreach ($restrictionOptions as $value => $label)<label><input type="checkbox" name="dietary_restrictions[]" value="{{ $value }}" @checked(in_array($value, $inputs['dietary_restrictions'], true))> {{ $label }}</label>@endforeach</fieldset>
                        </div>
                        <details class="methodology-more-inputs"><summary>Advanced input values</summary><div class="methodology-fields">
                            <label>High blood pressure feature<select name="features[HighBP]"><option value="0" @selected((int) $inputs['features']['HighBP'] === 0)>0 · No</option><option value="1" @selected((int) $inputs['features']['HighBP'] === 1)>1 · Yes</option></select></label>
                            <label>High cholesterol feature<select name="features[HighChol]"><option value="0" @selected((int) $inputs['features']['HighChol'] === 0)>0 · No</option><option value="1" @selected((int) $inputs['features']['HighChol'] === 1)>1 · Yes</option></select></label>
                            <label>Fruit frequency per day<input type="number" name="features[FruitFrequency]" min="0" max="100" step="0.1" value="{{ $inputs['features']['FruitFrequency'] }}"></label>
                            <label>Vegetable frequency per day<input type="number" name="features[VegetableFrequency]" min="0" max="100" step="0.1" value="{{ $inputs['features']['VegetableFrequency'] }}"></label>
                            <label>BMI<input type="number" name="features[BMI]" min="0" max="100" step="0.1" value="{{ $inputs['features']['BMI'] }}"></label>
                            <label>Smoking feature<select name="features[Smoker]"><option value="0" @selected((int) $inputs['features']['Smoker'] === 0)>0 · No</option><option value="1" @selected((int) $inputs['features']['Smoker'] === 1)>1 · Yes</option></select></label>
                            <label>General health (1–5)<input type="number" name="features[GenHlth]" min="1" max="5" value="{{ $inputs['features']['GenHlth'] }}"></label>
                            <label>Sex feature (0/1)<select name="features[Sex]"><option value="0" @selected((int) $inputs['features']['Sex'] === 0)>0</option><option value="1" @selected((int) $inputs['features']['Sex'] === 1)>1</option></select></label>
                            <label>Age category feature<input type="number" name="features[Age]" min="0" max="100" value="{{ $inputs['features']['Age'] }}"></label>
                        </div></details>
                        <button class="methodology-submit" type="submit">Evaluate synthetic inputs</button>
                    </form>

                    <section class="methodology-results" aria-labelledby="results-title" aria-live="polite">
                        <div class="methodology-results-heading"><h3 id="results-title">Rule evaluation result</h3><span>Re-evaluated when inputs change</span></div>
                        <div class="methodology-result-counts" aria-label="Rule evaluation counts"><div><strong>{{ $result['matches']->count() }}</strong><span>Initial matches</span></div><div><strong>{{ $result['suppressed']->count() }}</strong><span>Suppressed</span></div><div class="is-selected"><strong>{{ $result['selected']->count() }}</strong><span>Selected rules</span></div></div>
                        <div class="methodology-result-subhead"><h4>Selected recommendation rules</h4>@if($result['selected']->isNotEmpty())<span>Highest priority: {{ $result['selected']->max('priority') }}</span>@endif</div>
                        @forelse ($result['selected'] as $rule)
                            <article class="methodology-selected-card"><div class="methodology-rule-heading"><span class="methodology-rule-id">R{{ $rule->id }} · {{ str($rule->category)->replace('_', ' ')->title() }}</span><span class="methodology-priority">{{ $rule->priority }}</span></div><h5>{{ $rule->name }}</h5><p class="methodology-recommendation-copy">{{ $rule->recommendation_text }}</p><details><summary>Why this rule was selected</summary><ul>@foreach ($rulePresentations[$rule->id]['conditionLines'] as $line)<li>{{ $line }}</li>@endforeach</ul><p>Every required condition matched; this rule remained after the configured suppression checks.</p></details></article>
                        @empty
                            <p class="methodology-empty">No active rules matched these synthetic values.</p>
                        @endforelse
                        @if ($result['suppressed']->isNotEmpty())
                            <details class="methodology-suppressed-list"><summary>Suppressed matches ({{ $result['suppressed']->count() }})</summary>@foreach ($result['suppressed'] as $suppression)<article><strong>R{{ $suppression['rule']->id }} · {{ $suppression['rule']->name }}</strong><span>Priority {{ $suppression['rule']->priority }} · {{ str($suppression['rule']->category)->replace('_', ' ')->title() }}</span><p>{{ $suppression['reason'] }}</p></article>@endforeach</details>
                        @endif
                    </section>
                </div>
            </section>

            <section class="methodology-panel" id="calculation-logic" aria-labelledby="calculation-title">
                <div class="methodology-section-heading"><div><p class="eyebrow">03 / TECHNICAL EXPLANATION</p><h2 id="calculation-title">The calculation is Boolean</h2></div><span class="methodology-header-tag">IF · AND · THEN</span></div>
                <p class="methodology-section-intro">A rule matches when all of its required checks pass. This is a conditional decision, not a weighted recommendation score.</p>
                @if ($activityEvaluation)
                    @php($activityConditions = $activityEvaluation['rule']->conditions['feature_conditions']['ActivityMinutes'] ?? [])
                    @php($operatorSymbols = ['eq' => '=', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='])
                    <div class="methodology-calculation-grid">
                        <article class="methodology-code-panel"><p>Real active rule R{{ $activityEvaluation['rule']->id }} · Priority {{ $activityEvaluation['rule']->priority }}</p>
                            @foreach ($activityEvaluation['checks'] as $index => $check)@php($operator = array_keys($activityConditions)[$index] ?? '')<div><span>{{ $index === 0 ? 'IF' : 'AND' }} ActivityMinutes {{ $operatorSymbols[$operator] ?? $operator }} {{ $activityConditions[$operator] ?? '' }}</span><strong class="{{ $check['isTrue'] ? 'truth-true' : 'truth-false' }}">{{ $check['isTrue'] ? 'TRUE' : 'FALSE' }}</strong></div>@endforeach
                            <p>Current input: {{ $inputs['features']['ActivityMinutes'] }} minutes</p><b>{{ collect($activityEvaluation['checks'])->map(fn($check) => $check['isTrue'] ? 'TRUE' : 'FALSE')->implode(' AND ') }} = {{ $activityEvaluation['matched'] ? 'MATCHED' : 'NOT MATCHED' }}</b>
                        </article>
                        <div class="methodology-boundary-block"><h3>Boundary examples for the current rule</h3><p>Each value is evaluated using this active rule's stored comparisons.</p><div class="methodology-boundaries"><table class="methodology-table"><thead><tr><th scope="col">Minutes</th><th scope="col">Condition checks</th><th scope="col">Result</th></tr></thead><tbody>@foreach ($activityEvaluation['boundaries'] as $boundary)<tr><th scope="row">{{ $boundary['value'] }}</th><td>@foreach($boundary['checks'] as $check){{ $check['expression'] }}: <b>{{ $check['isTrue'] ? 'TRUE' : 'FALSE' }}</b>@if(!$loop->last)<br>@endif @endforeach</td><td><span class="methodology-status {{ $boundary['matched'] ? 'status-selected' : 'status-not-matched' }}">{{ $boundary['matched'] ? 'MATCH' : 'NO MATCH' }}</span></td></tr>@endforeach</tbody></table></div></div>
                    </div>
                @else
                    <p class="methodology-empty">No active rule with two ActivityMinutes range conditions is available to demonstrate. No example rule is substituted.</p>
                @endif
                <div class="methodology-formula"><div><strong>Formal rule matching</strong><span>Every listed condition must evaluate true. Allowed-value lists use a membership test.</span></div><code>M(Rᵢ) = Cᵢ₁ ∧ Cᵢ₂ ∧ ··· ∧ Cᵢₙ</code></div>
                <details class="methodology-technical-note"><summary>Additional evaluator details</summary><p>Feature comparisons support equality and numeric less-than/greater-than operators. Missing features and unsupported formats fail closed. Dietary inclusion requires at least one listed restriction; an exclusion rejects a rule when a listed restriction is present.</p></details>
            </section>

            <section class="methodology-panel" id="rule-library" aria-labelledby="library-title">
                <div class="methodology-section-heading"><div><p class="eyebrow">04 / TRANSPARENT RULE LIBRARY</p><h2 id="library-title">Inspect the rules behind the result</h2></div><span class="methodology-header-tag">{{ $counts['active'] }} active definitions</span></div>
                <p class="methodology-section-intro">Active rules from the current database. Statuses are evaluated against the synthetic profile above.</p>
                <div class="methodology-library-filters" role="search" aria-label="Filter active recommendation rules">
                    <div class="methodology-status-filters" aria-label="Evaluation status"><button type="button" class="is-active" aria-pressed="true" data-rule-status-button="">All {{ $counts['active'] }}</button><button type="button" aria-pressed="false" data-rule-status-button="selected">Selected</button><button type="button" aria-pressed="false" data-rule-status-button="suppressed">Suppressed</button><button type="button" aria-pressed="false" data-rule-status-button="not-matched">Not matched</button></div>
                    <label class="sr-only" for="rule-search">Search rules</label><input id="rule-search" type="search" value="{{ $query }}" placeholder="Search ID, title, category…" data-rule-search>
                    <label class="sr-only" for="rule-category">Filter by category</label><select id="rule-category" data-rule-category><option value="">All categories</option>@foreach ($counts['categories']->sortKeys() as $category => $count)<option value="{{ $category }}" @selected($categoryFilter === $category)>{{ str($category)->replace('_', ' ')->title() }} ({{ $count }})</option>@endforeach</select>
                </div>
                <div class="methodology-library-scroll" role="region" aria-label="Active recommendation rule table" tabindex="0"><table class="methodology-library-table"><thead><tr><th scope="col">Rule</th><th scope="col">Category</th><th scope="col">Priority</th><th scope="col">Evaluation</th></tr></thead><tbody>
                    @foreach ($rules as $rule)
                        @php($presentation = $rulePresentations[$rule->id])
                        @php($ruleSearchText = strtolower('R'.$rule->id.' '.$rule->name.' '.$rule->category.' '.implode(' ', $presentation['conditionLines']).' '.json_encode($rule->conditions ?? [])))
                        <tr data-rule-card data-rule-text="{{ $ruleSearchText }}" data-rule-category-value="{{ $rule->category }}" data-rule-status-value="{{ $presentation['status'] }}"><td><strong class="methodology-rule-id">R{{ $rule->id }}</strong><span>{{ $rule->name }}</span><details class="methodology-view-logic"><summary>View Logic</summary><p><b>Conditions</b></p><ul>@foreach ($presentation['conditionLines'] as $line)<li>{{ $line }}</li>@endforeach</ul><p><b>Current evaluation:</b> {{ $presentation['statusLabel'] }}</p>@if($presentation['status'] === 'suppressed')@foreach($result['suppressed'] as $suppression)@if($suppression['rule']->id === $rule->id)<p><b>Suppression reason:</b> {{ $suppression['reason'] }}</p>@endif @endforeach @elseif(in_array($rule->id, $result['matchedIds'], true))<p>All listed conditions passed for this synthetic input.</p>@else<p>At least one condition was false, missing or unsupported for this synthetic input.</p>@endif<p><b>Recommendation:</b> {{ $rule->recommendation_text }}</p><details class="methodology-raw-logic"><summary>Raw stored conditions (JSON)</summary><pre>{{ json_encode($rule->conditions ?? (object) [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></details></details></td><td>{{ str($rule->category)->replace('_', ' ')->title() }}</td><td>{{ $rule->priority }}</td><td><span class="methodology-status status-{{ $presentation['status'] }}">{{ $presentation['statusLabel'] }}</span></td></tr>
                    @endforeach
                </tbody></table></div>
                <p class="methodology-caption" data-rule-empty hidden>No active rules match these filters.</p>
                <p class="methodology-library-note">Higher priority affects ordering; it does not mean only one rule can be selected. Redundancy suppression is applied separately.</p>
                <details class="methodology-suppression-note"><summary>How priority and suppression work</summary><ul><li>Matched rules are ordered by higher priority first; ties use lower rule ID first.</li><li>An empty-condition fallback is removed if a matched non-empty-condition rule shares its category; this fallback check does not compare priority.</li><li>A preference-only rule can suppress a less-specific preference-only rule in the same category when its priority is equal or higher and its allowed values form a strict subset. Feature, outcome and dietary conditions do not participate in this dominance check.</li></ul></details>
            </section>

            <section class="methodology-panel" id="method-comparison" aria-labelledby="comparison-title">
                <div class="methodology-section-heading"><div><p class="eyebrow">05 / METHOD SELECTION</p><h2 id="comparison-title">Why choose a rule-based approach?</h2></div></div>
                <p class="methodology-section-intro">Different recommendation methods need different data and create different trade-offs. CarePulse currently uses saved preferences and predefined guidance rules.</p>
                <div class="methodology-comparison-wrap"><table class="methodology-comparison-table"><thead><tr><th scope="col">Approach</th><th scope="col">What it uses</th><th scope="col">Use in CarePulse</th></tr></thead><tbody>
                    <tr class="is-current"><th scope="row">Rule-based / knowledge-based <span>Selected</span></th><td>Predefined conditions, authorised risk results and user preferences.</td><td>Traceable decisions and works without recommendation training histories. Rules require expert review and upkeep.</td></tr>
                    <tr><th scope="row">Collaborative filtering</th><td>Previous interactions or ratings from users with similar preferences.</td><td>Not used: CarePulse does not have a sufficiently established recommendation-feedback dataset.</td></tr>
                    <tr><th scope="row">Content-based filtering</th><td>Attributes of content and a user's interest profile.</td><td>Used separately for educational article discovery by matching saved preferences with article metadata.</td></tr>
                    <tr><th scope="row">Machine-learned personalisation</th><td>Suitable labelled or behavioural data and a training/evaluation process.</td><td>Potential future capability. CarePulse has not validated a machine-learned recommendation model.</td></tr>
                </tbody></table></div>
            </section>

            <section class="methodology-panel" id="evidence-limits" aria-labelledby="evidence-title">
                <div class="methodology-section-heading"><div><p class="eyebrow">06 / EVIDENCE &amp; BOUNDARIES</p><h2 id="evidence-title">Recommendation Reliability and Scope</h2></div></div>
                <p class="methodology-section-intro">CarePulse uses predefined rules to provide consistent and explainable preventive health guidance. Recommendations support health awareness and informed lifestyle decisions without replacing professional medical advice.</p>
                <div class="methodology-limit-grid">
                    <article><span aria-hidden="true">!</span><h3>Clinical content is not validated here</h3><p>Rule thresholds and recommendation text need appropriate evidence and review. CarePulse provides preventive guidance, not diagnosis or treatment.</p></article>
                    <article><span aria-hidden="true">&#8599;</span><h3>Independent educational content discovery</h3><p>Educational articles are selected through a separate preference-based discovery mechanism using saved user preferences and article metadata.</p></article>
                    <article><span aria-hidden="true">≠</span><h3>No recommendation accuracy percentage</h3><p>Priority values order rules; they are not confidence scores. No rule-selection accuracy percentage has been measured or claimed.</p></article>
                    <article><span aria-hidden="true">✓</span><h3>Algorithm tests are not clinical validation</h3><p>Automated tests can check boundaries, specificity and repeatability. Clinical safety and usefulness need separate validation with appropriate expertise and evidence.</p></article>
                </div>
                <h3 class="methodology-faq-title">Frequently Asked Questions</h3>
                <details class="methodology-faq"><summary>“How does the algorithm calculate a recommendation?”</summary><p>It checks every active rule against the available result, feature values, preferences and dietary restrictions. Rules whose conditions all pass become matches; the service then applies its priority ordering and redundancy suppression checks.</p></details>
                <details class="methodology-faq"><summary>“Is priority a weighted recommendation score?”</summary><p>No. Priority is used to order matched rules and as part of one preference-specific suppression check. It is not a confidence, probability or weighted health score.</p></details>
                <details class="methodology-faq"><summary>&ldquo;How is the recommendation logic verified?&rdquo;</summary><p>Software-level verification checks whether the implementation returns expected rule matches and selections for defined conditions and synthetic inputs, including boundary values and suppression behaviour. These checks verify implementation consistency; they do not establish clinical validity, safety or effectiveness.</p></details>
                <p class="methodology-disclaimer"><strong>System Notice.</strong> The interactive rule explorer uses synthetic health profiles to demonstrate recommendation logic without accessing personal health records or modifying stored data. It is intended for informational purposes and does not provide medical diagnosis or treatment.</p>
            </section>

            <section class="methodology-panel methodology-reference-panel" aria-labelledby="references-title">
                <div class="methodology-section-heading"><div><p class="eyebrow">07 / RESEARCH FOUNDATIONS</p><h2 id="references-title">References &amp; further reading</h2></div></div>
                <p class="methodology-section-intro">Selected literature on chronic-disease recommenders, explainability and hybrid approaches is listed below. These references provide context; they do not validate CarePulse rules, whose implementation still requires software-level verification.</p>
                <ol class="methodology-references">
                    <li><span>1</span><p>Vieira, A. et al. (2023). “A systematic review on recommendation systems applied to chronic diseases.” <em>Intelligent Data Analysis, 27</em>(5), 1223–1265.</p><a href="https://doi.org/10.3233/IDA-220394" target="_blank" rel="noopener noreferrer">DOI: 10.3233/IDA-220394 ↗</a></li>
                    <li><span>2</span><p>Adomavicius, G. &amp; Tuzhilin, A. (2005). “Toward the Next Generation of Recommender Systems: A Survey of the State-of-the-Art and Possible Extensions.” <em>IEEE Transactions on Knowledge and Data Engineering, 17</em>(6), 734–749.</p><a href="https://doi.org/10.1109/TKDE.2005.99" target="_blank" rel="noopener noreferrer">DOI: 10.1109/TKDE.2005.99 ↗</a></li>
                    <li><span>3</span><p>Zhang, Y. &amp; Chen, X. (2020). “Explainable Recommendation: A Survey and New Perspectives.” <em>Foundations and Trends in Information Retrieval, 14</em>(1), 1–101.</p><a href="https://doi.org/10.1561/1500000066" target="_blank" rel="noopener noreferrer">DOI: 10.1561/1500000066 ↗</a></li>
                    <li><span>4</span><p>Burke, R. (2002). “Hybrid Recommender Systems: Survey and Experiments.” <em>User Modeling and User-Adapted Interaction, 12</em>(4), 331–370.</p><a href="https://doi.org/10.1023/A:1021240730564" target="_blank" rel="noopener noreferrer">DOI: 10.1023/A:1021240730564 ↗</a></li>
                </ol>
                <a class="methodology-back-top" href="#top">↑ Back to top</a>
            </section>
        </div>
    </div>
</article>
@endsection
