import { apiFailure } from '../../api/ApiResult.js';

export type AuthDeadline = 'deadline-unsent' | 'deadline-sent';

/** Distinguishes proof work we can leave behind from a mutation we cannot undo. */
export class AuthAttempt {
  sent = false;

  constructor(readonly withinDeadline: () => boolean = () => true) {}

  deadlineFailure() {
    return apiFailure(this.sent ? 'deadline-sent' : 'deadline-unsent');
  }
}
