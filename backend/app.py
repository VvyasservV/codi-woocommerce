#!/usr/bin/env python3
import os

import aws_cdk as cdk

from infra.stack import CodiWooStack

app = cdk.App()
CodiWooStack(
    app, "CodiWooCommerce",
    pey_base_url=app.node.try_get_context("pey_base_url") or "https://api.pey.mx",
    # cdk deploy -c codigo_registro=ALGO  (o CODIWC_CODIGO_REGISTRO). Vacío = alta abierta
    codigo_registro=app.node.try_get_context("codigo_registro") or os.environ.get("CODIWC_CODIGO_REGISTRO", ""),
    env=cdk.Environment(account=os.environ.get("CDK_DEFAULT_ACCOUNT"),
                        region=os.environ.get("CDK_DEFAULT_REGION", "us-east-1")),
)
app.synth()
