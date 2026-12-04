# Read-only class details reuse needs explicit layout boundaries

Type: feedback

The existing `lcd-collapsible-sections.js` enhances every `.lcd-section`, including
new read-only information pages. Use its `data-lcd-collapsible` opt-out when the
new page should keep all recorded information visible. Use the existing section
label element instead of a bare h3 that inherits the global large heading rule.

Page-only CSS in head is not loaded by the current PJAX swap. The new class-list
details links use `data-no-pjax` so their dedicated stylesheet loads on navigation.
Back-to-list filter state must be carried explicitly because the old class list
clears browser-restored search fields to avoid password-manager autofill.

The shared mobile shell has a late max-width rule based on the desktop sidebar.
The class-details route scopes its phone-width correction in sidebar-nav.css;
it measures the existing wrapped topbar so the information starts below it.
Wait for the sidebar transition to settle or disable animations in screenshots:
an immediate full-page capture after resizing can show an intermediate offset.

Verified with the actual authenticated native page in isolated Magento/MySQL on
4 December 2026. The localhost fixture bridge must account for both bare and
leading-dot fixture cookie domains after login renewal; do not change production
authentication settings to fix a localhost preview.
