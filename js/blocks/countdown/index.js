/**
 * The Countdown block's styles, and nothing else (BR-78).
 *
 * This file registers no block. The editor half of Countdown belongs to the add-on, so
 * that a free install is never shown a control it cannot use (decision 0037); what has
 * to be here is the layout, because the editor canvas is an iframe and only a block's
 * own `editorStyle` reaches inside it. The build needs a JavaScript entry to produce
 * that stylesheet, so this is it.
 */
import './editor.css';
