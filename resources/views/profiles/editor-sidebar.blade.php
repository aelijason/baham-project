<aside class="profile-editor-sidebar" aria-label="{{ __('profile_editor.guidance') }}">
    <section class="profile-guidance-card profile-completion-card" aria-labelledby="profile-sidebar-progress-title">
        <h2 id="profile-sidebar-progress-title">{{ __('profile.completion') }}</h2>
        <div class="profile-completion-summary"><div class="profile-completion-ring" style="--profile-progress: {{ $progress['percent'] }}%" role="img" aria-label="{{ __('profile.completion') }}: {{ $progress['percent'] }}%"><strong>{{ $progress['percent'] }}%</strong></div><p>{{ __('member.progress_count',['filled'=>$progress['filled'],'total'=>$progress['total']]) }}</p></div>
        <p class="profile-sidebar-caption">{{ __('profile_editor.progress_basis') }}</p>
    </section>
    <section class="profile-guidance-card profile-next-card" aria-labelledby="profile-next-title">
        <header><x-profile-icon name="target" /><div><h2 id="profile-next-title">{{ __('profile_editor.next_up') }}</h2><p>{{ __('profile_editor.next_help') }}</p></div></header>
        <nav class="profile-status-groups" aria-label="{{ __('profile_editor.section_status') }}">
            @foreach($profileGroups as $groupKey => [$groupTitle, $groupIcon, $groupSections])
                <details class="profile-status-group" data-profile-status-group="{{ $groupKey }}" @if($loop->first) open @endif>
                    <summary><span>{{ __($groupTitle) }}</span><small>{{ count($groupSections) }} {{ __('sections') }}</small></summary>
                    <div class="profile-status-links">
                        @foreach($groupSections as $key)
                            @php
                                [$title, $icon] = $editorSections[$key];
                                $saved = isset(($editorDetails?->data ?? [])[$key]) || ($key === 'photos' && $editorPhotos->isNotEmpty());
                                $existingFields = ['basic'=>['display_name','gender','marital_status','bio'],'location'=>['country','city'],'career'=>['education','occupation'],'culture'=>['languages']];
                                if(isset($existingFields[$key])) $saved = $saved || collect($existingFields[$key])->contains(fn($field)=>filled($profile?->{$field}));
                                if($key==='partner') $saved = $saved || collect(['age_min','age_max','gender','locations','education','marital_status','languages'])->contains(fn($field)=>filled($preference?->{$field}));
                            @endphp
                            <a href="#profile-section-{{ $key }}" data-profile-sidebar-step="{{ $key }}"><span class="profile-sidebar-dot {{ $sectionStatuses[$key] && $sectionStatuses[$key] !== 'draft' ? 'is-saved' : '' }}" aria-hidden="true">@if($sectionStatuses[$key] && $sectionStatuses[$key] !== 'draft')<x-profile-icon name="check" />@endif</span><span>{{ __($title) }}</span>@if($sectionStatuses[$key])<small>{{ __('completion.'.$sectionStatuses[$key]) }}</small>@endif</a>
                        @endforeach
                    </div>
                </details>
            @endforeach
        </nav>
    </section>
    <section class="profile-guidance-card profile-tips-card" aria-labelledby="profile-tips-title"><h2 id="profile-tips-title">{{ __('profile_editor.tips_title') }}</h2>
        @foreach($editorSections as $key=>[$title,$icon])<ul data-section-tip="{{ $key }}">
            @foreach(__('profile_editor.tips.'.$key) as $tip)<li><x-profile-icon name="check" /><span>{{ $tip }}</span></li>@endforeach
        </ul>@endforeach
        <ul data-section-tip="photos" hidden>@foreach(__('profile_editor.tips.photos') as $tip)<li><x-profile-icon name="check" /><span>{{ $tip }}</span></li>@endforeach</ul>
    </section>
    <p class="profile-sidebar-private"><x-profile-icon name="lock" />{{ __('profile_editor.private_short') }}</p>
</aside>
