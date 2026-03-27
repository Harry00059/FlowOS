<div class="settings-lab__savebar" x-bind:class="{ 'settings-lab__savebar--hot': dirty }">
    <div class="settings-lab__savebar-inner">
        <p class="settings-lab__savebar-hint" x-show="dirty" x-transition.opacity x-cloak>
            Unsaved edits — save to apply to new invoices.
        </p>
        <p class="settings-lab__savebar-hint settings-lab__savebar-hint--idle" x-show="!dirty">
            No pending changes in this section.
        </p>
        <button
            type="submit"
            class="settings-lab__savebtn"
            :class="{ 'settings-lab__savebtn--disabled': !dirty }"
            :disabled="!dirty"
        >
            <span class="settings-lab__savebtn-glow" aria-hidden="true"></span>
            <span class="settings-lab__savebtn-label">Save this section</span>
        </button>
    </div>
</div>
