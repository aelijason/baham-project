# Search Profiles disclosure matrix

**Owner decision, 12 December 2026:** These disclosure rules apply to normal-account development; synthetic-only availability is superseded as a requirement. See [OWNER_DEVELOPMENT_POLICY.md](OWNER_DEVELOPMENT_POLICY.md).

Eligibility, publication consent, visibility, current data, and bidirectional block checks apply before every profile response. Missing optional permissions mean private. Stored member-entered text is not automatically translated. See [field-by-field inventory](SEARCH_PROFILE_FIELD_INVENTORY.md) for the existing profile and preference fields.

| Existing field or group | Type | Member-facing disclosure and required permission | Searchability and implementation |
| --- | --- | --- | --- |
| Full legal name, birth date, created-for relationship | Personal / structured | Private; never returned. Age is derived separately. | Birth date and legal name are not indexed. |
| Display name | Member-entered | Existing display-name visibility setting controls a safe display name, first name or opaque ID; contact-like values and values containing the account's normalized legal name fall back to the opaque ID. | Name is not indexed or searchable. |
| Gender, age, marital status, height | Structured | Available after current profile eligibility and publication authorization; empty values hidden. | Indexed and filterable; current source is rechecked. |
| Have children | Structured | Optional family disclosure; child count and child information remain private. | Current family disclosure is required for explicit status filters; undisclosed is unknown. |
| Weight, profile headline, About Me | Number / free text | Private; About Me is intentionally restricted until authorized contact exchange. | Not indexed. |
| Country and city | Structured country / member-entered city | Country and canonical city choices are available after profile eligibility; arbitrary custom city text stays private because it may contain contact details. Exact address is never shown. A limited list of canonical city names has Urdu labels; arbitrary member text is not automatically translated. | Country and canonical city are indexed with source checks. |
| Nationality, state, residency status, relocation | Structured | Not disclosed by current field permissions. | Not indexed. |
| Religion and sect | Sensitive structured | Private cultural-storage consent and separate religion/sect display-and-search permission required. | Projected only while both permissions exist; current source checks fail closed after withdrawal. |
| Ethnicity | Sensitive structured | Private cultural-storage consent plus separate ethnicity display permission. | Separate explicit ethnicity search consent required; display permission alone does not grant searchability. |
| Traditions, caste, languages, practice, cultural values | Sensitive structured / custom | Private; cultural-storage consent is not display consent. | Not indexed. |
| Education, occupation, employment status | Structured | Available after current profile eligibility; empty values hidden. | Indexed and filterable with source checks. |
| Degree, study field, university, job title, sector, career plans | Structured / free text | Private pending a specific applicable disclosure permission; plans and other free text are not rendered. | Not indexed. |
| Company, income | Private structured / free text | Private; company and income are never returned by Search Profiles. | Not indexed. |
| Family values, structure, living arrangement, involvement | Structured | Separate family opt-in; only canonical choices shown. | Not indexed. |
| Brothers, sisters, family description | Number / free text | Private; family free text is not rendered. | Not indexed. |
| Lifestyle habits, diet, exercise, personality, interests, values and future preferences | Structured / potentially custom | Separate lifestyle opt-in and canonical choices only. Religious dietary needs also require dietary consent; custom entries are excluded. | Not indexed. |
| Partner looking-for, maximum age/height, marital status, countries, education, profession, employment, children and overseas preferences | Structured | Separate partner-preference opt-in; only canonical choices shown. | Supported saved choices can be applied to the viewer's own search; candidate willingness filters require partner disclosure. |
| Partner religion and sect | Sensitive structured | Partner-preference opt-in; sect only applies with Islam selected. | Supported as viewer filters; candidate profile data uses its own religion/sect permission. |
| Partner ethnicity | Sensitive structured | Partner-preference and separate ethnicity display opt-ins. | Viewer preference can be applied; candidate ethnicity requires separate search consent. |
| Partner Expectations | Free text | Intentionally private until authorized contact exchange. | Not indexed or interpreted as a score. |
| Phone, email, WhatsApp, guardian and contact details | Contact data | Private; never returned. | Not indexed. |
| Photos | Encrypted private media | Only approved member photos after explicit authorization; every image request repeats access checks. | No media bytes or private URLs in the index. |
| CNIC, identity-review images and notes | Sensitive private verification data | Never disclosed through Search Profiles. | Not indexed. Method-specific reviewed badge is separately derived. |
| Privacy, security, settings, internal IDs | Private operational data | Not disclosed; permissions are enforced server-side. | No raw private settings returned. |
