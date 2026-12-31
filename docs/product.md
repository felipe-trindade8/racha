# Soccer Management System

System to manage weekly soccer matches for a group of friends.

## Objectives

- Control group members
- Financial control with monthly and occasional expenses and payments
- Cash flow control based on finances
- Control of member attendance at matches
- Manage player rosters
- Balanced team division
- Score recording
- Front-end mobile first

## Business Context

A group of approximately 20 to 30 players meets weekly on saturdays to play soccer in a fixed place, blue against red.
A match has two halves of 45 minutes and a 10 minute break. Players arrive by 15:45 and it starts at 16:00.
Each player pays a monthly fee that covers field rental, equipment and other expenses.
Before each match, players confirm attendance.
Based on attended players, balanced teams are generated.
Substitutions ocurr in the half time, keeping the teams balanced.
A scale of players are used to substitute players.
Players who do not start are candidates to enter for either team.
A rotation scale records who sat out each half, and is kept as even as possible.
At half time, players leave and enter the match following the scale.
After the match, the score and statistics are recorded.

## Users

- Administrator
- Player

## MVP Functionalities

### Attendance

- Confirm attendance
- Confirmation list
- Attendance status (available/injured)

### Finances

- Monthly payment
- Cash flow
- Expenses

### Matches

- Match creation
- Result history
- Match score

### Player profile

- Create player
- Update player
- Inactivate player
- Player positions

## Future Functionalities

### Team Balancing (implemented)

Generate balanced teams based on:

- Player rating (1-5)
- Preferred positions
- Attendance confirmation
  The system should attempt to keep the average rating of both teams as close as possible.

Business rules:

- An administrator generates both rosters of a `planned` match from the active
  players confirmed as `available` whose monthly payment is not overdue (at
  least two). Generating again replaces the
  current rosters.
- Each team is one goalkeeper and six outfield players. Goalkeepers are brought
  forward to start when needed; without one, anyone can fill in.
- Team sizes differ by at most one. After the goalkeepers, close average ratings
  take precedence; spreading the preferred positions decides between equally
  close splits.
- Late players and those who missed the previous match, for any reason, only
  start when there are not enough others. No-shows are left out.
- Guests come after everyone else, goalkeepers included: they only start to
  complete the teams.

### Rotation Scale (implemented)

Decides who sits out each half, keeping the number of times as even as possible.
A player serves the scale by being present and sitting out:

- First half: available for the match but not starting.
- Second half: started and was replaced at half time.

Business rules:

- The halves are counted separately, over `finished` matches. The scale is worked
  out from them, so correcting a match corrects it.
- When more players are available than places, guests sit out first, then late
  players and those who missed the previous match. Among the others, whoever sat
  out a half in the last match they attended is spared while someone else can sit
  out; then goes who served that half fewer times, then who served it longest ago.
- Who leaves at half time follows the same order among the starters, guests
  included, with the second-half counts.
- A draw decides only between players still tied. The page says who was drawn, and
  the result changes only when the teams are generated again.
- Whoever is in goal is outside the scale and leaves only for another goalkeeper.
  There are no fixed goalkeepers: one who plays outfield in a match follows it.
- Sitting out as a penalty, for being late or having missed the previous match, or
  because of an overdue payment, does not count as serving. Nor does being absent.
- Administrators set how many times each player had served each half on paper.
  Whoever has no such count starts level with the member who served the fewest
  times when they first attend.
- Every role sees the scale, with the dates served.

### Reports (implemented)

Administrator-only. Match data comes from `finished` matches, optionally within a
range of months.

- Financial: open monthly payments by player, with the months, the total and
  whether any is overdue. Former members are included while they owe something.
- Players: matches attended and missed, halves played and average match rating of
  the current roster, without guests. Matches from before the player joined are not missed.
- Matches: matches, wins, draws, losses and points rate of every rostered player.
  The points rate is the share of the possible points won, with 3 for a win and 1
  for a draw. No-shows get no result.

## Entities

### User

Represent s user that can access the plataform.

- Id
- Email
- Password
- Role
- PlayerId

### Player

Represents a member of the group or a guest.

- Id
- Name
- Nickname
- Rating
- Status
- IsGuest
- JoinedAt (optional)
- Positions
- Phone

Business rules:

- Players edit their own name, nickname, phone and positions. Only administrators
  change the rating, status and joining date or mark a player as a guest.
- A player may have a shirt number, from 1 to 99, edited by administrators. Numbers
  may repeat; the form only warns about it.
- Matches from before a player joined are never missed. Without a joining date,
  the day the player was registered counts.
- Guests are not charged the monthly payment, are not warned about for absences
  and are left out of the players report.
- A guest confirmed for a match only starts to complete the teams and, at half
  time, enters after the other substitutes. Giving up a place for a guest is a
  manual change by the administrator.

### GameMatch

Represents played and planned matches. Named `GameMatch` (table
`game_matches`) because `Match` is a reserved keyword in PHP 8+.

- Id
- Date
- Team A Id
- Team B Id
- Status
- Notes (optional)

Business rules:

- Recording a score sets each team's `result` and moves the match from
  `planned` to `finished`, optionally capturing a per-player `game_rating`
  (1–5).
- A `finished` match is locked: it cannot be scored again until it is
  reopened (status back to `planned`). This keeps a settled result from
  being overwritten underneath its finished state.
- A `planned` match that will not take place, for example because of rain, can be
  `cancelled`. It is locked until reopened and counts neither as play time nor as
  an absence. Its teams and attendance are kept.
- Administrators write the notes at any status, for example why the match was
  cancelled. Every role reads them.
- Administrators save the match sheet as a PDF, at any status: one A4 page with the
  date, score, teams, reserves, half-time substitutions, who came and who is
  missing, and the notes. What is not known yet stays blank. It has no phones,
  ratings or payments.
- Reopening keeps the recorded results and ratings as the starting point of the
  correction; scoring the match again overwrites them.

### GameMatchTeam

Represents teams that play matches. There should be only 2 per match.

- Id
- GameMatch Id
- Team Name
- Formation (defenders-midfielders-forwards, for example 2-3-1)
- Result

Business rules:

- While the match is `planned`, an administrator arranges both teams: formations,
  who starts in each slot, who waits on the bench and who is not picked. The slot
  gives the position the player lines up in.
- Only players the teams could be generated with can be added. Those already on a
  roster can always be moved.
- Changing the lineup removes the substitutions it makes impossible.

### TeamPlayer

Represents relation of player and team.

- Id
- GameMatchTeam Id
- Player Id
- Position
- Slot (place in the formation, 0 being the goalkeeper)
- Game Rating
- IsStarter

### Substitution

Represents substitutions that might happen in game.

- Id
- GameMatchTeam Id
- Player Id In
- Player Id Out

Business rules:

- Each team starts with up to 7 players. Generating the teams leaves the others
  out of both; an administrator can still put players on a bench by hand.
- Substitutions happen only at half time, so no match time is recorded. Each one
  brings an available player who is not starting, from either bench or none, on
  for a starter. A player enters one team only.
- Whoever enters is part of that team and can be rated. Whoever does not enter
  has not played the match.
- Play time is counted in halves over finished matches: a starter plays 2, or 1
  when replaced; a substitute who enters plays 1; everyone else plays 0.
- Play time is only reported; the rotation scale decides who plays.
- The suggestion considers every available player who is not starting, in the same
  order used to generate the teams, and brings on as many as possible. The rotation
  scale decides who leaves. Each one entering then replaces the closest rating;
  ties go to the closest teams, then to a shared position. Administrators may
  adjust it before saving.
- The substitutions of a `finished` or `cancelled` match are locked until it is
  reopened.

### Attendance

Represents attendance list with status for better plan.

- Id
- Player Id
- GameMatch Id
- Status (available/injured/missing, where `missing` means the player cannot
  attend the match)
- Confirmed
- Arrival (on_time/late/absent, where `absent` means the player did not show up)

A player has at most one attendance record per match (unique on player +
match).

Business rules:

- The list closes at 12:00 on match day. An answer given or changed later is
  marked `late`.
- Administrators are warned about active members who missed the last 4 matches
  without notice: no answer, or confirmed and did not show up. Any other answer
  is notice. Matches that were cancelled or have no attendance and no roster do
  not count. Nobody is deactivated automatically.
- While the match is `planned`, an administrator can record or correct the answer
  of any active player, for example one given on WhatsApp, and their arrival.
  Marking the arrival of a player who has not answered also confirms them, and
  the chosen arrival is kept even after the list closed.

### FinancialTransaction

Represents any money movement in the group.

- Id
- Player Id (optional)
- Description
- Amount
- Type (income/expense)
- Category (optional, expenses only)
- Date
- Status (open/paid)

Business rules:

- The monthly payment is charged to every active member; injured players pay half.
  It is due by the second Saturday of its month.
- Players with an overdue monthly payment do not play: they are left out when the
  teams are generated. Only administrators and the player themself see the debt.
- A transaction's details (player, description, amount, type,
  category, date) can only
  be edited while it is `open`. A `paid` transaction is locked and must be
  reopened (status back to `open`) before any further edit.
- Cash flow reports `income`, `expense` and `balance = income − expense`. By
  default it considers only `paid` transactions (realized money), so the
  default balance is `paid income − paid expense`. The cash-flow endpoint
  accepts a `status` filter (`paid` default, `open`, or `all`) to also report
  pending or combined movements, and an optional `from`/`to` month range.
- An expense may have a category: field rental, meat, drinks, charcoal, bread,
  sauces, disposables or other. The cash flow totals the expenses of the period
  by category; with those without one, they add up to the total expense.
