@php
    $foodPatternGuides = [
        ['name' => 'No preference', 'icon' => 'circle', 'description' => 'No specific food pattern is selected; you can choose foods from a variety of groups.', 'examples' => [['salad', 'Vegetables'], ['apple', 'Fruit'], ['beans', 'Beans'], ['grain', 'Grains'], ['fish', 'Fish']], 'source' => null],
        ['name' => 'Plant-forward', 'icon' => 'leaf', 'description' => 'Meals place plant foods at the centre. This label alone does not exclude meat, fish, eggs or dairy.', 'examples' => [['salad', 'Vegetables'], ['apple', 'Fruit'], ['beans', 'Beans'], ['grain', 'Whole grains'], ['fish', 'Optional fish']], 'source' => ['WHO: Plant-based diets', 'https://iris.who.int/bitstream/handle/10665/349086/WHO-EURO-2021-4007-43766-61591-eng.pdf']],
        ['name' => 'Vegetarian', 'icon' => 'salad', 'description' => 'A food pattern that excludes meat and fish. Some vegetarians include eggs and dairy products.', 'examples' => [['salad', 'Vegetables'], ['apple', 'Fruit'], ['tofu', 'Tofu'], ['egg', 'Eggs, where included'], ['milk', 'Dairy, where included']], 'source' => ['NHS: The vegetarian diet', 'https://www.nhs.uk/live-well/eat-well/how-to-eat-a-balanced-diet/the-vegetarian-diet/']],
        ['name' => 'Vegan', 'icon' => 'sprout', 'description' => 'A plant-based pattern that excludes foods from animals, including dairy products and eggs.', 'examples' => [['salad', 'Vegetables'], ['beans', 'Beans'], ['tofu', 'Tofu'], ['apple', 'Fruit'], ['grain', 'Grains']], 'source' => ['NHS: The vegan diet', 'https://www.nhs.uk/live-well/eat-well/how-to-eat-a-balanced-diet/the-vegan-diet/']],
        ['name' => 'Pescatarian', 'icon' => 'fish', 'description' => 'A food pattern that avoids meat but includes fish and seafood. Eggs and dairy may also be included.', 'examples' => [['salad', 'Vegetables'], ['grain', 'Grains'], ['beans', 'Beans'], ['fish', 'Fish'], ['egg', 'Eggs, where included']], 'source' => ['Health New Zealand: Plant-based eating', 'https://www.healthnz.govt.nz/health-topics/keeping-healthy/eating-well/plant-based-eating']],
    ];

    $dietaryRestrictionGuides = [
        ['name' => 'None', 'icon' => 'circle-minus', 'description' => 'No specific dietary restrictions are selected.', 'examples' => [], 'clarification' => null, 'source' => null],
        ['name' => 'Lactose-free', 'icon' => 'milk', 'description' => 'Avoids lactose, a natural sugar found in animal milk and some dairy products.', 'examples' => [['milk', 'Milk'], ['ice-cream', 'Ice cream'], ['yoghurt', 'Yoghurt'], ['cheese', 'Some cheeses']], 'clarification' => 'Lactose-free dairy may still contain milk proteins. Lactose-free does not mean safe for someone with a milk allergy.', 'clarification_source' => ['NHS: Cow’s milk allergy guidance', 'https://www.cuh.nhs.uk/patient-information/milk-allergy/'], 'source' => ['NIDDK: Lactose intolerance nutrition', 'https://www.niddk.nih.gov/health-information/digestive-diseases/lactose-intolerance/eating-diet-nutrition']],
        ['name' => 'Gluten-free', 'icon' => 'wheat', 'description' => 'Excludes gluten, a protein found in wheat, barley and rye.', 'examples' => [['bread', 'Wheat bread'], ['pasta', 'Regular pasta'], ['noodles', 'Wheat noodles'], ['cookie', 'Wheat-based biscuits']], 'clarification' => 'Gluten-free versions may be available. Check ingredients and food labels; this list is not exhaustive.', 'source' => ['NIDDK: Celiac disease nutrition', 'https://www.niddk.nih.gov/health-information/digestive-diseases/celiac-disease/eating-diet-nutrition']],
        ['name' => 'Nut avoidance', 'icon' => 'nut', 'description' => 'Avoids specified nuts and foods containing those nuts.', 'examples' => [['nut', 'Almonds'], ['nut', 'Cashews'], ['nut', 'Walnuts'], ['snack', 'Nut-containing snacks']], 'clarification' => 'Peanuts and tree nuts are different food groups. This preference does not identify which foods are safe for an individual.', 'source' => ['NHS: Food allergy', 'https://www.nhs.uk/conditions/food-allergy/']],
        ['name' => 'Seafood avoidance', 'icon' => 'fish', 'description' => 'Avoids fish, shellfish or both, depending on the person’s requirements.', 'examples' => [['fish', 'Fish'], ['shrimp', 'Prawns'], ['crab', 'Crab'], ['squid', 'Squid']], 'clarification' => 'Fish and shellfish allergies are distinct. These examples are not exhaustive and do not guarantee allergy-safe meals.', 'source' => ['NHS: Food allergy', 'https://www.nhs.uk/conditions/food-allergy/']],
        ['name' => 'Other', 'icon' => 'clipboard-list', 'description' => 'For other dietary restrictions or food-related preferences not covered by these options.', 'examples' => [], 'clarification' => 'Select Other to show the existing field where you can describe your additional preference or restriction.', 'source' => null],
    ];
@endphp

<dialog class="cp-dialog preference-guide-dialog" id="food-pattern-guide" data-preference-guide-dialog="food" aria-labelledby="food-pattern-guide-title" aria-describedby="food-pattern-guide-subtitle">
    <header class="preference-guide-header">
        <div>
            <h2 id="food-pattern-guide-title">Understanding Food Patterns</h2>
            <p id="food-pattern-guide-subtitle">Learn what each food pattern means before choosing the option that best describes your eating habits.</p>
        </div>
        <button class="preference-guide-close secondary" type="button" aria-label="Close food pattern information" data-preference-guide-close><x-icon name="close" size="20" /></button>
    </header>
    <div class="preference-guide-list">
        @foreach ($foodPatternGuides as $guide)
            <article class="preference-guide-item" data-food-guide-value="{{ Illuminate\Support\Str::slug($guide['name']) }}">
                <div class="preference-guide-item-heading">
                    <x-icon :name="$guide['icon']" size="22" />
                    <h3>{{ $guide['name'] }}</h3>
                </div>
                <p>{{ $guide['description'] }}</p>
                @if ($guide['examples'])
                    <ul class="preference-guide-examples" aria-label="Representative foods for {{ $guide['name'] }}">
                        @foreach ($guide['examples'] as [$icon, $example])
                            <li><x-icon :name="$icon" size="16" /><span>{{ $example }}</span></li>
                        @endforeach
                    </ul>
                @endif
                @if ($guide['source'])
                    <a class="preference-guide-source" href="{{ $guide['source'][1] }}" target="_blank" rel="noopener noreferrer">{{ $guide['source'][0] }} <span aria-hidden="true">↗</span></a>
                @endif
            </article>
        @endforeach
    </div>
</dialog>

<dialog class="cp-dialog preference-guide-dialog" id="dietary-restrictions-guide" data-preference-guide-dialog="restrictions" aria-labelledby="dietary-guide-title" aria-describedby="dietary-guide-subtitle">
    <header class="preference-guide-header">
        <div>
            <h2 id="dietary-guide-title">Understanding Dietary Restrictions</h2>
            <p id="dietary-guide-subtitle">Learn what each dietary restriction means and which foods commonly contain the relevant ingredients.</p>
        </div>
        <button class="preference-guide-close secondary" type="button" aria-label="Close dietary restriction information" data-preference-guide-close><x-icon name="close" size="20" /></button>
    </header>
    <div class="preference-guide-list">
        @foreach ($dietaryRestrictionGuides as $guide)
            <article class="preference-guide-item" data-dietary-guide-value="{{ Illuminate\Support\Str::slug($guide['name']) }}">
                <div class="preference-guide-item-heading">
                    <x-icon :name="$guide['icon']" size="22" />
                    <h3>{{ $guide['name'] }}</h3>
                </div>
                <p>{{ $guide['description'] }}</p>
                @if ($guide['examples'])
                    <ul class="preference-guide-examples" aria-label="Common foods for {{ $guide['name'] }}">
                        @foreach ($guide['examples'] as [$icon, $example])
                            <li><x-icon :name="$icon" size="16" /><span>{{ $example }}</span></li>
                        @endforeach
                    </ul>
                @endif
                @if ($guide['clarification'])
                    <p class="preference-guide-clarification">{{ $guide['clarification'] }}</p>
                    @if (! empty($guide['clarification_source']))
                        <a class="preference-guide-source" href="{{ $guide['clarification_source'][1] }}" target="_blank" rel="noopener noreferrer">{{ $guide['clarification_source'][0] }} <span aria-hidden="true">↗</span></a>
                    @endif
                @endif
                @if ($guide['source'])
                    <a class="preference-guide-source" href="{{ $guide['source'][1] }}" target="_blank" rel="noopener noreferrer">{{ $guide['source'][0] }} <span aria-hidden="true">↗</span></a>
                @endif
            </article>
        @endforeach
    </div>
    <p class="preference-guide-disclaimer">These explanations are provided for general dietary awareness. Dietary preferences and restrictions are self-reported and do not represent a medical diagnosis or confirmed food allergy. CarePulse does not guarantee allergen-free recommendations.</p>
</dialog>
