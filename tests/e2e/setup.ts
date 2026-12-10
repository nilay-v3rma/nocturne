import { randomBytes } from 'node:crypto';
import { EDITOR, wp } from './wp';

/** Create a Festival Editor with a one-off password; remove it afterwards. */
export default function setup() {
	process.env.E2E_PASSWORD = randomBytes( 18 ).toString( 'hex' );
	const remove = () => { try { wp( 'user', 'delete', EDITOR, '--yes' ); } catch { /* not there */ } };
	remove();
	wp( 'user', 'create', EDITOR, 'e2e@example.com', '--role=festival_editor', `--user_pass=${ process.env.E2E_PASSWORD }` );
	return remove;
}
