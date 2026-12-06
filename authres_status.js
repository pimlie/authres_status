/*
 * authres_status plugin
 * @author pimlie
 */

var authres_status = {
    insertrow: function(evt) {
        if (typeof(rcmail.env.authres_flags[evt.uid]) !== "undefined") {
            $('.fromto', evt.row.obj).prepend($('<span/>').html(rcmail.env.authres_flags[evt.uid]));
        }
    }
};

window.rcmail && rcmail.addEventListener('init', function(evt) {
    if (rcmail.gui_objects.messagelist) {
        rcmail.addEventListener('insertrow', authres_status.insertrow);
    }
});
