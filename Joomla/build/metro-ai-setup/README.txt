Metro AI - set-up files for TestJoomla

1. Get your token: Joomla > your profile (Edit Account) > Joomla API Token.
2. Set METRO_AI_TOKEN to your token once, on your computer (the token is then in none of these files):
   Windows (PowerShell):  [Environment]::SetEnvironmentVariable('METRO_AI_TOKEN', (Read-Host 'Paste your Joomla API token'), 'User')
   macOS / Linux:         read -rs T && echo "export METRO_AI_TOKEN='$T'" >> ~/.zshrc   (or ~/.bashrc), then open a new terminal
   macOS apps started from the Dock (Claude Desktop): also  launchctl setenv METRO_AI_TOKEN "$METRO_AI_TOKEN"  (again after a restart)
   VS Code needs nothing: it asks once and keeps the token in its secure storage.
   If an app does not pass the variable on (some Claude Desktop set-ups), add "env": {"METRO_AI_TOKEN": "<token>"} to its metro-ai entry - the token is then in that one file, so keep it out of git and synced folders.
   An environment variable is still readable by programs that run as you; keep your computer account to yourself,
   and reset the token in Edit Account if you think it was seen.
3. Copy the folder's contents:
   antigravity/    into your project (or ~/.gemini/config/ for every project)
   claude-code/    into your project (or ~/.claude/ for every project)
   claude-desktop/ claude_desktop_config.json: Settings > Developer > Edit Config (needs Node.js);
                   metro-ai/: zip it and add it under Settings > Capabilities > Skills
   codex/          into your home folder (~/.codex/)
   vscode/         into your project
4. Restart the app. Ask: "Use metro-ai to recommend charts for a table".

MCP address: https://localhost/joomla/api/index.php/v1/metroai/mcp
