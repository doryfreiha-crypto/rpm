<?php
/**
 * Partial: options editor for the "Add Question" form in questionnaire_edit.php.
 * Renders an empty opt-row list plus an "+ Add Option" button.
 * The edit form for existing questions renders its own inline version with pre-filled values.
 */
?>
<div style="font-size:.78rem;font-weight:700;margin:.6rem 0 .4rem">Answer Options</div>
<div id="addOptsList">
  <!-- Dynamic rows injected by addOptRow() / pre-seeded with one blank row -->
  <div class="opt-row">
    <input type="text"  name="opt_text[]"  placeholder="Option text" style="flex:1">
    <input type="text"  name="opt_value[]" class="opt-val" placeholder="value_key">
    <select name="opt_priority[]" style="width:120px;font-size:.75rem">
      <option value="advisory">Advisory</option>
      <option value="warning" selected>Warning</option>
      <option value="critical">Critical</option>
    </select>
    <label style="display:flex;align-items:center;gap:.2rem;font-size:.72rem;white-space:nowrap;cursor:pointer">
      <input type="checkbox" name="opt_auto_flag[0]" value="1"> Flag
    </label>
    <label style="display:flex;align-items:center;gap:.2rem;font-size:.72rem;white-space:nowrap;cursor:pointer">
      <input type="checkbox" name="opt_is_none[0]" value="1"> None
    </label>
    <button type="button" class="btn btn-sm btn-danger"
            onclick="this.closest('.opt-row').remove()" style="padding:.1rem .4rem">✕</button>
  </div>
</div>
<button type="button" class="btn btn-sm btn-secondary"
        style="margin-top:.3rem;font-size:.75rem"
        onclick="addOptRow('addOptsList')">+ Add Option</button>
