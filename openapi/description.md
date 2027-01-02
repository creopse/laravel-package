The HTTP API of a Creopse site: its contents, its forms, its accounts and its settings.

**Answers.** An answer is a JSON object with `data`, and sometimes a `message`. An error has a `message`, and an `errorCode` when a program can act on it. The keys are in camelCase, in the answers as in the requests.

**Access.** Without a sign-in, only the operations marked as such. The others need an account, by its session on the site or by a token (`Authorization: Bearer …`), and the permission that their description gives.

**Lists.** With `pageSize`, a list is an object that holds the page asked for and `meta`. Without it, it is the plain list of all.

**Partial changes.** `PATCH` does the same as `PUT`: the fields left out are not changed.

**Limits.** 600 calls a minute by default, and fewer for the sign-in and the forms.
