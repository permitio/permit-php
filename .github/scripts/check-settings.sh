#!/usr/bin/env bash
set -euo pipefail

# Checks that nobody can release without an approval. GitHub creates a missing environment without
# protection when a job names it, so a job with no secrets has to run this first.
if ! environment=$(gh api "repos/$GITHUB_REPOSITORY/environments/release"); then
  echo '::error::Cannot read the environment release. An administrator has to create it.'
  exit 1
fi
if ! jq -e '.name == "release" and .can_admins_bypass == false
  and .deployment_branch_policy != null
  and any(.protection_rules[]?; .type == "required_reviewers" and (.reviewers | length > 0))' \
  <<<"$environment" >/dev/null; then
  echo '::error::The environment release needs required reviewers, no bypass for administrators' \
    'and a list of allowed branches.'
  exit 1
fi

# Packagist takes each new tag for a release.
rulesets=$(gh api "repos/$GITHUB_REPOSITORY/rulesets?targets=tag&per_page=100" --jq '.[].id')
protected=false
for id in $rulesets; do
  ruleset=$(gh api "repos/$GITHUB_REPOSITORY/rulesets/$id")
  if jq -e '.enforcement == "active" and .target == "tag"
    and .conditions.ref_name.exclude == []
    and any(.conditions.ref_name.include[]; . == "~ALL" or . == "refs/tags/**")
    and ["creation", "deletion", "update"] - [.rules[].type] == []' \
    <<<"$ruleset" >/dev/null; then
    protected=true
  fi
done
if [[ $protected != true ]]; then
  echo '::error::No active ruleset restricts who can create, update and delete every tag.'
  exit 1
fi
echo 'A release needs an approval, and only those on the bypass list can create a tag.'
