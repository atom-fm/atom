# Release notes

## 2.3.1

- Add rollBackIfActive() and disconnect() to PdoConnection so long-running applications can release unfinished work without opening an unused connection.
- Clear the shared model database only when it still belongs to the application being shut down.
