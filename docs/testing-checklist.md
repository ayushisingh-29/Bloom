# Bloom testing checklist

## Authentication

- [ ] Registration works and creates 6 default categories
- [ ] Registering the same email again is refused
- [ ] A short password and mismatched passwords are refused
- [ ] Login works with the right password
- [ ] A wrong password and an unknown email show the same message
- [ ] Logout works
- [ ] After logout, private pages redirect to login
- [ ] The Back button after logout does not show private data

## Tasks

- [ ] Add, edit and delete (with confirmation) work
- [ ] Completing a task gives +10 points once only
- [ ] Unticking and ticking again gives no extra points
- [ ] Priority, due date, time and category save correctly
- [ ] Search, all 7 filters, category filter and all 5 sorts work
- [ ] A custom category can be created, and duplicates are refused
- [ ] Subtasks can be added, ticked and deleted
- [ ] Drag-and-drop order is saved
- [ ] Daily and weekly repeats create exactly one next task
- [ ] Late repeats skip missed dates
- [ ] Another user cannot open or change my tasks

## Calendar

- [ ] Month, week and day views show the right tasks
- [ ] Today is highlighted and navigation works
- [ ] A task can be added on a chosen date
- [ ] Invalid dates in the address bar do not break the page

## Habits

- [ ] Add, edit and delete work
- [ ] Marking done twice does not create a second record
- [ ] +5 points once per habit per day
- [ ] Current and best streak are correct (checked with test data)
- [ ] The weekly strip, heatmap, percentage and badges are correct

## Focus room

- [ ] Start, pause, resume and reset work
- [ ] The timer stays correct after switching tabs and after refreshing
- [ ] A reset session is not counted
- [ ] An early "complete" request is refused by the server
- [ ] A finished focus session gives +15 points once
- [ ] Breaks give no points

## Garden

- [ ] Points total matches the reward records
- [ ] Items unlock at the right thresholds
- [ ] Growth stages change as points increase
- [ ] Fake points sent from the browser are ignored
- [ ] Refreshing does not unlock or notify twice

## Journal

- [ ] Entry saves with a mood, and only one per day is allowed
- [ ] Edit and delete work
- [ ] Search by keyword, mood and date works
- [ ] Another user cannot read or delete my entries

## Analytics and dashboard

- [ ] Dashboard numbers match the database
- [ ] Analytics numbers match the database for all three periods
- [ ] Empty accounts show friendly empty states

## Notifications and settings

- [ ] Overdue, due soon, habit, focus and garden notifications appear once each
- [ ] Mark read and mark all read work
- [ ] Notification switches stop new notifications
- [ ] Accent colour and theme persist after logout
- [ ] An invalid accent colour is refused

## Responsive design

- [ ] Desktop and laptop layouts work
- [ ] Tablet layout works
- [ ] Phone layout (375px) has no sideways scrolling
- [ ] The mobile menu opens and closes
- [ ] Light and dark themes are readable everywhere
