{{-- One "layout for some readers" rule. Needs $i, $rule, $layouts. --}}
<div class="gs-rule" data-gs-rule>
    <select data-no-select2 data-select2-ignore name="rules[{{ $i }}][by]" class="g-select is-small" aria-label="Readers with this" data-gs-rule-by>
        <option value="role" @selected(($rule['by'] ?? 'role') === 'role')>Role</option>
        <option value="permission" @selected(($rule['by'] ?? '') === 'permission')>Permission</option>
    </select>
    <input type="text" name="rules[{{ $i }}][value]" class="g-input is-small" value="{{ $rule['value'] ?? '' }}"
           list="{{ ($rule['by'] ?? 'role') === 'role' ? 'gs-role-names' : '' }}" placeholder="Name, for example Learner" aria-label="Role or permission name" maxlength="150">
    <span class="gs-rule-uses">see it inside</span>
    <select data-no-select2 data-select2-ignore name="rules[{{ $i }}][view]" class="g-select is-small" aria-label="Layout">
        @foreach ($layouts as $layout)
            <option value="{{ $layout }}" @selected(($rule['view'] ?? '') === $layout)>{{ $layout }}</option>
        @endforeach
    </select>
    <button type="button" class="g-icon-btn is-danger" data-gs-remove-rule aria-label="Remove this rule"><x-guide::icon name="x-lg" /></button>
    @if (is_int($i))
        @include('guide::manage.settings.error', ['key' => 'rules.'.$i.'.value'])
        @include('guide::manage.settings.error', ['key' => 'rules.'.$i.'.view'])
    @endif
</div>
