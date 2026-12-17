<div class="profile-editor" data-profile-editor data-geography-url="{{ asset('data/profile-geography.json') }}" data-cities-url="{{ asset('data/profile-cities') }}" data-choice-help="{{ __('profile_editor.choice_help') }}">
    @php
        $profileGroups = [
            'profile' => ['My profile', 'user-round', ['basic', 'location', 'career', 'family', 'contact']],
            'background' => ['Background & lifestyle', 'sparkles', ['culture', 'lifestyle']],
        ];
        $sectionGroups = [];
        foreach ($profileGroups as $groupKey => [$groupTitle, $groupIcon, $groupSections]) {
            foreach ($groupSections as $groupSection) $sectionGroups[$groupSection] = $groupKey;
        }
        $editorSections = collect(array_merge(...array_map(fn ($group) => $group[2], array_values($profileGroups))))->mapWithKeys(fn ($key) => [$key => $editorSections[$key]])->all();
        $sectionRequired = \App\Modules\Profiles\ProfileCompletion::requiredFields(auth()->user(), $profile, $editorDetails);
        $sectionStatuses = [];
        foreach ($editorSections as $key => $_) {
            $saved = isset(($editorDetails?->data ?? [])[$key]);
            $required = $sectionRequired[$key] ?? [];
            $sectionStatuses[$key] = !$saved ? null : ($required && in_array(false, $required, true) ? 'draft' : ($required ? 'complete' : 'saved'));
        }
    @endphp
    <nav class="profile-breadcrumb" aria-label="{{ __('profile_editor.breadcrumb') }}"><a href="{{ route('member.home') }}">{{ __('member.dashboard') }}</a><span aria-hidden="true">›</span><span>{{ __('member.my_profile') }}</span></nav>
    <header class="profile-editor-heading"><div><h1>{{ __('profile_editor.title') }}</h1><p>{{ __('profile_editor.intro') }}</p></div><div class="profile-editor-progress"><span>{{ __('profile.completion') }}</span><strong>{{ $progress['percent'] }}%</strong><progress value="{{ $progress['filled'] }}" max="{{ $progress['total'] }}">{{ $progress['percent'] }}%</progress></div></header>
    @if(blank(data_get($editorValues, 'location.home_address')))<x-home-address-reminder />@endif
    <nav class="profile-group-tabs" aria-label="{{ __('Profile categories') }}">
        @foreach($profileGroups as $groupKey => [$groupTitle, $groupIcon, $groupSections])
            <a href="#profile-section-{{ $groupSections[0] }}" data-profile-group-tab="{{ $groupKey }}"><x-profile-icon :name="$groupIcon" /><span>{{ __($groupTitle) }}</span><small>{{ count($groupSections) }} {{ __('sections') }}</small></a>
        @endforeach
        <a href="#profile-section-photos" data-profile-group-tab="photos"><x-profile-icon name="camera" /><span>{{ __('Photos & gallery') }}</span></a>
    </nav>
    @foreach($profileGroups as $groupKey => [$groupTitle, $groupIcon, $groupSections])
        <nav class="profile-section-nav" aria-label="{{ __($groupTitle) }} {{ __('sections') }}" data-profile-section-nav="{{ $groupKey }}" @if($groupKey !== 'profile') hidden @endif>
            @foreach($groupSections as $groupSection)
                @php [$sectionTitle, $sectionIcon] = $editorSections[$groupSection]; @endphp
                <a href="#profile-section-{{ $groupSection }}" data-profile-step="{{ $groupSection }}"><x-profile-icon :name="$sectionIcon" /><span>{{ __($sectionTitle) }}</span></a>
            @endforeach
        </nav>
    @endforeach
    <nav class="profile-section-nav" aria-label="{{ __('Photos & gallery') }} {{ __('sections') }}" data-profile-section-nav="photos" hidden>
        <a href="#profile-section-photos" data-profile-step="photos"><x-profile-icon name="camera" /><span>{{ __('Manage photos') }}</span></a>
    </nav>
    <div class="profile-editor-layout"><div class="profile-editor-panels">
    @foreach($editorSections as $section => [$title, $icon])
    <section class="profile-panel" id="profile-section-{{ $section }}" data-profile-panel="{{ $section }}" data-profile-group="{{ $sectionGroups[$section] }}" aria-labelledby="profile-title-{{ $section }}">
        @if($section === 'privacy')<span class="profile-legacy-anchor" id="privacy" aria-hidden="true"></span>@endif
        <header class="profile-panel-heading"><span class="profile-section-icon"><x-profile-icon :name="$icon" /></span><div><h2 id="profile-title-{{ $section }}">{{ __($title) }}</h2><p>{{ __('profile_editor.step', ['current' => $loop->iteration, 'total' => count($editorSections)]) }}</p></div>@if($sectionStatuses[$section])<span class="profile-saved-badge">{{ __('completion.'.$sectionStatuses[$section]) }}</span>@endif</header>
        @if(in_array($section, ['location','culture','career','contact','privacy','notifications']))<p class="profile-section-note">{{ __('profile_editor.'.$section) }}</p>@endif
            <form method="POST" action="{{ route('profile.section.update', $section) }}" class="profile-section-form" data-profile-section-form="{{ $section }}">
                @csrf @method('PUT')
                @if($section === 'career')
                    @php
                        $careerFields = \App\Modules\Profiles\ProfileFields::fields('career');
                    @endphp
                    @foreach(['education_group' => ['education','degree','study_field','university'], 'employment_group' => ['employment_status','occupation','job_title','company','sector']] as $group => $names)
                        <section class="profile-field-group" aria-labelledby="career-group-{{ $group }}">
                            <header><h3 id="career-group-{{ $group }}">{{ __('profile_editor.'.$group) }}</h3><p>{{ __('profile_editor.'.$group.'_help') }}</p></header>
                            <div class="profile-editor-grid">
                                @foreach($names as $name)
                                    @php
                                        $field = $careerFields[$name];
                                    @endphp
                                    <x-profile-editor-field :field="$field" :name="$name" section="career" :value="$editorValues['career'][$name] ?? null" />
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                    <details class="profile-additional-details" @if($errors->has('career_plans')) open @endif>
                        <summary>{{ __('profile_editor.additional_details') }} <small>{{ __('profile.optional') }}</small></summary>
                        <div class="profile-editor-grid"><x-profile-editor-field :field="$careerFields['career_plans']" name="career_plans" section="career" :value="$editorValues['career']['career_plans'] ?? null" /></div>
                    </details>
                @else
                    <div @class(['profile-editor-grid', 'profile-lifestyle-grid' => $section === 'lifestyle'])>
                        @foreach(\App\Modules\Profiles\ProfileFields::fields($section) as $name => $field)
                            @continue(($section === 'location' && $name === 'residency_status') || ($field['deferred'] ?? false))
                            @php
                                $value = $editorValues[$section][$name] ?? null;
                                if($name === 'age') $value = auth()->user()->birth_date ? \Carbon\CarbonImmutable::parse(auth()->user()->birth_date, 'Asia/Karachi')->age : '';
                                $locationCountry = old('_profile_section') === 'location' ? old('country') : ($editorValues['location']['country'] ?? null);
                                $locationState = old('_profile_section') === 'location' ? old('state') : ($editorValues['location']['state'] ?? null);
                                $locationCountry = is_string($locationCountry) ? $locationCountry : null;
                                $locationState = is_string($locationState) ? $locationState : null;
                                if($name === 'state') $field['options'] = \App\Modules\Profiles\ProfileFields::states($locationCountry);
                                if($section === 'location' && $name === 'city') $field['options'] = \App\Modules\Profiles\ProfileFields::cities($locationCountry, $locationState);
                            @endphp
                            <x-profile-editor-field :field="$field" :name="$name" :section="$section" :value="$value" />
                        @endforeach
                    </div>
                @endif
                @if($section === 'basic')
                    @php
                        $permissionSubjects = [
                            'myself' => __('profile_editor.permission_subjects.myself'),
                            'son' => __('profile_editor.permission_subjects.son'),
                            'daughter' => __('profile_editor.permission_subjects.daughter'),
                            'brother' => __('profile_editor.permission_subjects.brother'),
                            'sister' => __('profile_editor.permission_subjects.sister'),
                            'relative' => __('profile_editor.permission_subjects.relative'),
                            'friend' => __('profile_editor.permission_subjects.friend'),
                            'other' => __('profile_editor.permission_subjects.other'),
                        ];
                        $selectedRelationship = old('_profile_section') === 'basic' ? old('profile_created_for') : ($editorValues['basic']['profile_created_for'] ?? 'myself');
                        $permissionDeclared = old('_profile_section') === 'basic' ? old('permission_declaration') : (($editorValues['basic']['permission_declared_at'] ?? null) !== null);
                    @endphp
                    <div class="profile-consent" data-permission-declaration data-permission-subjects="{{ json_encode($permissionSubjects, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) }}">
                        <header class="profile-consent-heading"><x-profile-icon name="shield-check" /><div><strong>{{ __('profile_editor.permission_title') }}</strong></div></header>
                        <label class="profile-check"><input name="permission_declaration" type="checkbox" value="1" @checked($permissionDeclared)><span data-permission-copy data-template="{{ __('profile_editor.permission_statement', ['subject' => ':subject']) }}">{{ __('profile_editor.permission_statement', ['subject' => $permissionSubjects[$selectedRelationship] ?? $permissionSubjects['relative']]) }}</span></label>
                        @error('permission_declaration')<p class="field-error">{{ $message }}</p>@enderror
                        <small class="profile-input-help">{{ __('profile_editor.permission_disclaimer') }}</small>
                    </div>
                    <div class="profile-consent">
                        <label class="profile-check"><input name="candidate_permission" type="checkbox" value="1" @checked(old('_profile_section') === 'basic' ? old('candidate_permission') : !empty($editorValues['basic']['candidate_permission_declared_at']))><span>{{ __('profile_editor.candidate_permission') }}</span></label>
                        <small class="profile-input-help">{{ __('profile_editor.candidate_permission_help') }}</small>
                        @error('candidate_permission')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endif
                @if($section === 'location')
                    <details class="profile-additional-details" @if($errors->has('residency_status')) open @endif>
                        <summary>{{ __('profile_editor.additional_details') }} <small>{{ __('profile.optional') }}</small></summary>
                        <div class="profile-editor-grid">
                            <x-profile-editor-field :field="\App\Modules\Profiles\ProfileFields::fields('location')['residency_status']" name="residency_status" section="location" :value="$editorValues['location']['residency_status'] ?? null" />
                        </div>
                    </details>
                @endif
                @if($section === 'culture')<div class="profile-consent"><header class="profile-consent-heading"><x-profile-icon name="shield-check" /><div><strong>{{ __('profile_editor.culture_private_title') }}</strong><p>{{ __('profile_editor.culture_private_help') }}</p></div></header><label class="profile-check"><input name="sensitive_consent" type="checkbox" value="1" @checked(old('_profile_section') === 'culture' ? old('sensitive_consent') : !empty($editorValues['culture']['consented_at']))>{{ __('profile_editor.sensitive_consent') }}</label>@error('sensitive_consent')<p class="field-error">{{ $message }}</p>@enderror<label class="profile-check"><input name="ethnicity_search_consent" type="checkbox" value="1" @checked(old('_profile_section') === 'culture' ? old('ethnicity_search_consent') : !empty($editorValues['culture']['ethnicity_search_consented_at']))>{{ __('search_profiles.ethnicity_consent') }}</label>@error('ethnicity_search_consent')<p class="field-error">{{ $message }}</p>@enderror</div>@endif
                @if($section === 'lifestyle')<div class="profile-consent"><label class="profile-check"><input name="dietary_consent" type="checkbox" value="1" @checked(old('_profile_section') === 'lifestyle' ? old('dietary_consent') : !empty($editorValues['lifestyle']['dietary_consented_at']))>{{ __('profile_editor.dietary_consent') }}</label>@error('dietary_consent')<p class="field-error">{{ $message }}</p>@enderror</div>@endif
                @if($section === 'notifications')<p class="profile-section-note">{{ __('Essential security and transactional notices remain enabled.') }}</p>@endif
                <footer class="profile-form-actions">@if(!$loop->first)<a class="profile-back" href="#profile-section-{{ array_keys($editorSections)[$loop->index-1] }}"><x-profile-icon name="arrow-left" />{{ __('profile_editor.back') }}</a>@endif<div><button type="submit" name="intent" value="save" formnovalidate class="profile-save-draft baham-interactive"><x-profile-icon name="check" />{{ __('profile_editor.save') }}</button><button type="submit" name="intent" value="continue" class="profile-save-next baham-interactive">{{ __('profile_editor.continue') }}<x-profile-icon name="arrow-right" /></button></div></footer>
            </form>
    </section>
    @endforeach
    <section class="profile-panel" id="profile-section-photos" data-profile-panel="photos" data-profile-group="photos" aria-labelledby="profile-title-photos" hidden>
        <header class="profile-panel-heading"><span class="profile-section-icon"><x-profile-icon name="camera" /></span><div><h2 id="profile-title-photos">{{ __('Photos & gallery') }}</h2><p>{{ __('profile_editor.photo_subtitle') }}</p></div></header>
        @include('profiles.photos')
    </section>
    </div>
    @include('profiles.editor-sidebar')
    </div>
</div>
