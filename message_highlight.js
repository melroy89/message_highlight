var mh_cur_row;

$(document).ready(function() {
  if(window.rcmail) {

    /* listen to roundcube insertrow event so we can color the rows */
    rcmail.addEventListener('insertrow', mh_insert_row);

    /* listen to receive row event after asking for another row */
    rcmail.addEventListener('plugin.mh_receive_row', mh_receive_row);

    $('.rcmfd_mh_header').each(function() { mh_update_match(this); });
    $(document)
      .on('change', '.rcmfd_mh_header', function() { mh_update_match(this); })
      .on('change', '.mh_operator', function() {
        mh_update_match($(this).closest('.mh_preferences_row').find('.rcmfd_mh_header')[0]);
      })
      .on('click', '.mh_delete', function() { mh_delete(this); })
      .on('click', '.mh_add', function() { mh_add(this); })
      .on('click', '.mh_up, .mh_down', function() { mh_move(this); });
    mh_update_priority();
  }
});

function mh_update_match(header) {
  var row = $(header).closest('.mh_preferences_row');
  var operator = row.find('.mh_operator');
  var addressHeader = ['from', 'to', 'cc'].indexOf(header.value) !== -1;
  operator.find('option[value!="contains"]').prop('disabled', !addressHeader);
  if (!addressHeader) operator.val('contains');
  row.find('.mh_operator_control').toggle(addressHeader);
  row.find('.mh_subject_operator').toggle(header.value === 'subject');
  row.find('.mh_match_value').toggle(header.value !== 'unread');
  var input = row.find('.rcmfd_mh_input');
  var examples = { address: 'billing@example.com', domain: 'example.com' };
  input.attr('placeholder', examples[operator.val()] || input.attr('data-contains-example'));
}

/* insert row event to color a mail row */
function mh_insert_row(evt) {

    var element = evt.row.obj;
    var message = rcmail.env.messages && rcmail.env.messages[evt.row.uid];
    if (!element || !message || !message.flags) return;
    var flags = message.flags;
    if (!flags.plugin_mh_color && !flags.plugin_mh_unread) return;

    var previous;
    function update() {
      var color = (element.classList.contains('unread') && flags.plugin_mh_unread) || flags.plugin_mh_color || '';
      if (color === previous) return;
      previous = color;
      var row = $(element);
      row.toggleClass('rcmfd_mh_row', !!color);
      if (rcmail.env.mh_elastic) {
        row.toggleClass('mh_edge', !!rcmail.env.mh_edge);
        element.style.setProperty('--mh-color', color);
        element.style.setProperty('--mh-foreground', color ? mh_foreground(color) : '');
      } else {
        element.style.backgroundColor = color;
        var level = color && brightness(color);
        row.toggleClass('rcmfd_mh_row_dark', !!color && level !== null && level < 123);
      }
    }
    update();
    if (flags.plugin_mh_unread) {
      new MutationObserver(update).observe(element, {attributes: true, attributeFilter: ['class']});
    }
}

function mh_update_priority() {
  var rows = $('.mh_preferences_row');
  rows.find('.mh_up, .mh_down').prop('disabled', false);
  rows.first().find('.mh_up').prop('disabled', true);
  rows.last().find('.mh_down').prop('disabled', true);
}

function mh_move(button) {
  var row = $(button).closest('tr');
  var up = $(button).hasClass('mh_up');
  var neighbor = up ? row.prev() : row.next();
  if (!neighbor.find('.mh_preferences_row').length) return;

  if (up) row.insertBefore(neighbor);
  else row.insertAfter(neighbor);

  mh_update_priority();
  if (button.disabled) row.find(up ? '.mh_down' : '.mh_up').trigger('focus');
  else button.focus();
}

/* delete a settings row */
function mh_delete(button) {
  if (confirm(rcmail.get_label('message_highlight.deleteconfirm'))) {
    $(button).closest('tr').remove();
    mh_update_priority();
  }
}

// do an ajax call to get a new row
function mh_add(button) {
  mh_cur_row = $(button).closest('tr', '.mh_preferences');
  lock = rcmail.set_busy(true, 'loading');
  rcmail.http_request('plugin.mh_add_row', '', lock);
}

// ajax return call
function mh_receive_row(data) {
  var row = $('<tr class="form-group row"><td colspan="2" style="width: 100%;">'+data.row+'</td></tr>');
  $(mh_cur_row).after(row);

  $(row).find('.mh_color_input').mColorPicker();

  row.find('.rcmfd_mh_header').each(function() { mh_update_match(this); });
  mh_update_priority();

}

/* calculate the brightness of a color */
function brightness(hex) {
    var shorthandRegex = /^#?([a-f\d])([a-f\d])([a-f\d])$/i;
    hex = hex.replace(shorthandRegex, function(m, r, g, b) {
        return '#' + r + r + g + g + b + b;
    });
    var rgb = hex.match(/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i)
    if (rgb === null) {
        return null;
    }
    rgb = rgb.slice(1,4)
             .map(function(x) { return parseInt(x, 16); });

    return (rgb[0] * 299 + rgb[1] * 587 + rgb[2] * 114) / 1000
}


// Choose the higher contrast of black and white using relative luminance.
function mh_foreground(color) {
  var hex = color.slice(1);
  if (!/^([0-9a-f]{3,4}|[0-9a-f]{6})$/i.test(hex)) return 'inherit';
  var alpha = hex.length === 4 ? parseInt(hex[3], 16) / 15 : 1;
  if (hex.length <= 4) hex = hex.slice(0, 3).replace(/./g, c => c + c);
  var channels = hex.match(/../g).map(pair => {
    var value = alpha * parseInt(pair, 16) / 255 + (1 - alpha);
    return value <= 0.04045 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4);
  });
  var luminance = channels[0] * 0.2126 + channels[1] * 0.7152 + channels[2] * 0.0722;
  return (luminance + 0.05) / 0.05 >= 1.05 / (luminance + 0.05) ? '#000' : '#fff';
}
