#!/usr/bin/env bash
# user-login smoke: register -> authorize(PKCE) -> login non-admin -> token
B=${B:-http://localhost:8080}; U=${U:-zz-smoke}; P=${P:-Smoke123!}
W=$(mktemp -d)
REG=$(curl -s -X POST $B/oauth/mcp/register -H 'Content-Type: application/json' -d '{"client_name":"smoke-user","redirect_uris":["http://localhost:9/cb"],"grant_types":["authorization_code","refresh_token"],"token_endpoint_auth_method":"client_secret_post"}')
CID=$(echo "$REG"|python3 -c 'import sys,json;print(json.load(sys.stdin)["client_id"])'); CSEC=$(echo "$REG"|python3 -c 'import sys,json;print(json.load(sys.stdin)["client_secret"])')
VER=$(python3 -c 'import secrets;print(secrets.token_urlsafe(48))'); CH=$(python3 -c "import hashlib,base64;print(base64.urlsafe_b64encode(hashlib.sha256(b'$VER').digest()).rstrip(b'=').decode())")
AUTH="$B/oauth/v2/authorize?client_id=$CID&response_type=code&redirect_uri=http%3A%2F%2Flocalhost%3A9%2Fcb&state=s1&code_challenge=$CH&code_challenge_method=S256"
curl -s -L -c "$W/jar" -b "$W/jar" "$AUTH" -o /dev/null
curl -s -c "$W/jar" -b "$W/jar" -o /dev/null -d "_username=$U" --data-urlencode "_password=$P" $B/oauth/v2/authorize_login_check
LOC=$(curl -s -c "$W/jar" -b "$W/jar" -o /dev/null -w '%{redirect_url}' -d "accepted=Aceitar" -d "fos_oauth_server_authorize_form[client_id]=$CID" -d "fos_oauth_server_authorize_form[response_type]=code" --data-urlencode "fos_oauth_server_authorize_form[redirect_uri]=http://localhost:9/cb" -d "fos_oauth_server_authorize_form[state]=s1" -d "fos_oauth_server_authorize_form[scope]=" "$AUTH")
CODE=$(echo "$LOC" | sed 's/.*[?&]code=//;s/&.*//')
curl -s -X POST $B/oauth/v2/token -d grant_type=authorization_code -d client_id=$CID -d client_secret=$CSEC -d code=$CODE --data-urlencode redirect_uri=http://localhost:9/cb -d code_verifier=$VER > "$W/tokresp.json"
cat "$W/tokresp.json"; echo
echo "CID=$CID; CSEC=$CSEC" > "$W/vars"
echo "files in: $W"
