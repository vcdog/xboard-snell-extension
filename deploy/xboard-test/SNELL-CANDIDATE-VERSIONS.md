# Snell candidate version observations

The approved package is selected by three environment variables in the test Compose override.

- XSE_PRODUCT_CANDIDATE_TAG selects the immutable GitHub prerelease.
- XSE_PRODUCT_CANDIDATE_NODE pins the installer source and executable revision.
- XSE_PRODUCT_CANDIDATE_CORE pins the embedded core source recorded in candidate-provenance.json.

The maintenance page displays these approved values independently of runtime observations.
The authenticated Machine inventory reports the build tag and exact Node and Core commits.
Reports expire after 75 seconds. Missing, malformed or expired reports display unknown.
Version observations never grant admission, extend leases, select binaries or change billing.
A different version is displayed without triggering an upgrade.

The detach-uat1 candidate (release 495338790, workflow 51456842777) pins Node 0dfb4b1ec2afbc16e8f4e1220abb7733395d2e12 and Core c912a5b0f1ec67ac455d1b4e7bd766c0b18a02b8.
Linux ARM64 is cross-built. Its native runtime has not been verified by this release workflow.
Existing release tags and assets must never be replaced.

To publish a later candidate, update the reviewed source pins and dispatch the Node
snell-m5-dev2.yml workflow at the reviewed Node commit with candidate_tag set.
The approved-candidate job runs targeted package tests, builds both architectures,
writes provenance and checksum manifests, and publishes a new prerelease.
Update the three approved environment values together after verifying its assets.

For deployment, back up the effective test Compose override, keep its other keys,
and recreate only the test xboard service so its environment takes effect.
Validate the authenticated database identity and Compose project before deployment.
Production deployments require their own authorization.
