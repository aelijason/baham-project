# Search profile field disclosure inventory

Reviewed against SEARCH_PROFILES_DISCLOSURE_MATRIX.md and current ProfileFields. Eligibility, publication consent, current source values and bidirectional blocks apply before any profile response. Free text and unspecified values remain private. This inventory describes server-side implementation; browser acceptance is pending.

| Section | Existing field | Current disclosure and condition |
| --- | --- | --- |
| basic | `full_name` | Intentionally private; not disclosed by current permissions |
| basic | `display_name` | Visibility setting; safe alias only |
| basic | `profile_created_for` | Intentionally private; not disclosed by current permissions |
| basic | `gender` | Eligible profile |
| basic | `birth_date` | Private; derived age only |
| basic | `age` | Eligible profile; derived |
| basic | `marital_status` | Eligible profile |
| basic | `have_children` | Family disclosure opt-in |
| basic | `children_count` | Intentionally private; not disclosed by current permissions |
| basic | `height` | Eligible profile |
| basic | `weight` | Intentionally private; not disclosed by current permissions |
| basic | `headline` | Intentionally private; not disclosed by current permissions |
| basic | `bio` | Intentionally private; not disclosed by current permissions |
| location | `nationality` | Intentionally private; not disclosed by current permissions |
| location | `country` | Eligible profile |
| location | `state` | Intentionally private; not disclosed by current permissions |
| location | `city` | Eligible profile; canonical city only |
| location | `residency_status` | Intentionally private; not disclosed by current permissions |
| location | `relocate` | Intentionally private; not disclosed by current permissions |
| career | `education` | Eligible profile |
| career | `degree` | Intentionally private; not disclosed by current permissions |
| career | `study_field` | Intentionally private; not disclosed by current permissions |
| career | `university` | Intentionally private; not disclosed by current permissions |
| career | `employment_status` | Eligible profile |
| career | `occupation` | Eligible profile; canonical option only |
| career | `job_title` | Intentionally private; not disclosed by current permissions |
| career | `company` | Intentionally private; not disclosed by current permissions |
| career | `sector` | Intentionally private; not disclosed by current permissions |
| career | `income_currency` | Intentionally private; not disclosed by current permissions |
| career | `income_range` | Intentionally private; not disclosed by current permissions |
| career | `career_plans` | Intentionally private; not disclosed by current permissions |
| culture | `religion` | Culture storage consent and religion disclosure |
| culture | `sect` | Culture storage consent, religion disclosure and Islam |
| culture | `religious_traditions` | Intentionally private; not disclosed by current permissions |
| culture | `ethnicity` | Culture storage consent and ethnicity display opt-in |
| culture | `caste` | Intentionally private; not disclosed by current permissions |
| culture | `mother_tongue` | Intentionally private; not disclosed by current permissions |
| culture | `other_languages` | Intentionally private; not disclosed by current permissions |
| culture | `religious_practice` | Intentionally private; not disclosed by current permissions |
| culture | `cultural_values` | Intentionally private; not disclosed by current permissions |
| family | `family_values` | Family disclosure opt-in; canonical options |
| family | `family_type` | Family disclosure opt-in; canonical options |
| family | `brothers` | Intentionally private; not disclosed by current permissions |
| family | `sisters` | Intentionally private; not disclosed by current permissions |
| family | `living_arrangement` | Family disclosure opt-in; canonical options |
| family | `family_involvement` | Family disclosure opt-in; canonical options |
| family | `family_about` | Intentionally private; not disclosed by current permissions |
| lifestyle | `smoking` | Lifestyle disclosure opt-in; canonical options |
| lifestyle | `drinking` | Lifestyle disclosure opt-in; canonical options |
| lifestyle | `diet` | Lifestyle disclosure opt-in; canonical options |
| lifestyle | `religious_diet` | Lifestyle opt-in and dietary consent; canonical options |
| lifestyle | `exercise` | Lifestyle disclosure opt-in; canonical options |
| lifestyle | `personality` | Lifestyle disclosure opt-in; canonical options |
| lifestyle | `interests` | Lifestyle disclosure opt-in; canonical options |
| lifestyle | `personal_values` | Lifestyle disclosure opt-in; canonical options |
| lifestyle | `marriage_timeline` | Lifestyle disclosure opt-in; canonical options |
| lifestyle | `future_living` | Lifestyle disclosure opt-in; canonical options |
| lifestyle | `future_children` | Lifestyle disclosure opt-in; canonical options |
| partner | `looking_for` | Partner disclosure opt-in; canonical options |
| partner | `age_max` | Partner disclosure opt-in; canonical options |
| partner | `height_max` | Partner disclosure opt-in; canonical options |
| partner | `marital_statuses` | Partner disclosure opt-in; canonical options |
| partner | `accept_children` | Partner disclosure opt-in; canonical options |
| partner | `countries` | Partner disclosure opt-in; canonical options |
| partner | `religions` | Partner disclosure opt-in; canonical options |
| partner | `sects` | Partner opt-in; Islam must be selected |
| partner | `ethnicities` | Partner and ethnicity display opt-ins |
| partner | `overseas` | Partner disclosure opt-in; canonical options |
| partner | `education_levels` | Partner disclosure opt-in; canonical options |
| partner | `professions` | Partner disclosure opt-in; canonical options |
| partner | `employment_statuses` | Partner disclosure opt-in; canonical options |
| partner | `expectations` | Intentionally private; not disclosed by current permissions |
| contact | `phone_country` | Intentionally private; not disclosed by current permissions |
| contact | `contact_phone` | Intentionally private; not disclosed by current permissions |
| contact | `same_mobile` | Intentionally private; not disclosed by current permissions |
| contact | `whatsapp` | Intentionally private; not disclosed by current permissions |
| contact | `alternate` | Intentionally private; not disclosed by current permissions |
| contact | `guardian_name` | Intentionally private; not disclosed by current permissions |
| contact | `guardian_relationship` | Intentionally private; not disclosed by current permissions |
| contact | `guardian_phone` | Intentionally private; not disclosed by current permissions |
| contact | `guardian_consent` | Intentionally private; not disclosed by current permissions |
| contact | `contact_person` | Intentionally private; not disclosed by current permissions |
| contact | `contact_method` | Intentionally private; not disclosed by current permissions |
| contact | `contact_time` | Intentionally private; not disclosed by current permissions |
| privacy | `visibility` | Intentionally private; not disclosed by current permissions |
| privacy | `display_name_visibility` | Intentionally private; not disclosed by current permissions |
| privacy | `photo_visibility` | Intentionally private; not disclosed by current permissions |
| privacy | `income_visible` | Intentionally private; not disclosed by current permissions |
| privacy | `online_visible` | Intentionally private; not disclosed by current permissions |
| privacy | `last_active_visible` | Intentionally private; not disclosed by current permissions |
| privacy | `disclose_family` | Intentionally private; not disclosed by current permissions |
| privacy | `disclose_lifestyle` | Intentionally private; not disclosed by current permissions |
| privacy | `disclose_partner` | Intentionally private; not disclosed by current permissions |
| privacy | `disclose_ethnicity` | Intentionally private; not disclosed by current permissions |
| privacy | `disclose_religion` | Intentionally private; not disclosed by current permissions |
| privacy | `anonymous` | Intentionally private; not disclosed by current permissions |
| privacy | `interests_from` | Intentionally private; not disclosed by current permissions |
| privacy | `allow_matchmaking` | Intentionally private; not disclosed by current permissions |
| privacy | `blocked_members` | Intentionally private; not disclosed by current permissions |
| privacy | `pause` | Intentionally private; not disclosed by current permissions |
| security | `timezone` | Intentionally private; not disclosed by current permissions |
| notifications | `new_match` | Intentionally private; not disclosed by current permissions |
| notifications | `new_interest` | Intentionally private; not disclosed by current permissions |
| notifications | `profile_view` | Intentionally private; not disclosed by current permissions |
| notifications | `mutual_match` | Intentionally private; not disclosed by current permissions |
| notifications | `photo_access` | Intentionally private; not disclosed by current permissions |
| notifications | `contact_unlock` | Intentionally private; not disclosed by current permissions |
| notifications | `membership` | Intentionally private; not disclosed by current permissions |
| notifications | `payment` | Intentionally private; not disclosed by current permissions |
| notifications | `case_updates` | Intentionally private; not disclosed by current permissions |
| notifications | `email` | Intentionally private; not disclosed by current permissions |
| notifications | `sms` | Intentionally private; not disclosed by current permissions |
| notifications | `whatsapp` | Intentionally private; not disclosed by current permissions |
| notifications | `promotional` | Intentionally private; not disclosed by current permissions |

Profile photos require a current explicit grant on every image request; identity documents, notes, legal names and contact details are never returned through Search Profiles. See ProfileDisclosureInventoryTest, SyntheticPhotoAccessTest and ProfileSearchIndexTest for authorization and freshness coverage.

The legacy `preferences` columns map `gender` to looking-for, `age_max`, `locations` to countries, `education` to education levels and `marital_status` to marital statuses under the partner opt-in. Legacy `age_min` and `languages` are not included in the approved partner disclosure matrix and remain private. `user_id`, timestamps and internal identifiers are private.
