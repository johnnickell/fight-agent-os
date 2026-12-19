"""Draw the admission recovery path; see README.md for the source trace."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

REVISION = "e06001b0a5ac75f09277589c6df5d81a22e3a91d"


def step(label, key):
    return Node(label, nodeid=key)


def flow(label):
    return Edge(label=label, style="dotted", color="#2F577A")


with Diagram(
    "Continue a refused Build stage | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: control flow. Scope: admission recovery only.",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.25", "splines": "polyline"},
    node_attr={"fontname": "DejaVu Sans", "fontsize": "12", "shape": "box",
               "style": "rounded", "fixedsize": "false", "width": "0", "height": "0.5"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10"},
):
    entry = step("1. Active Build or ordinary Build resume\nfight_build_continue_stage: TASK + original attempt", "entry")
    subject = step("2. stages.mjs: continueStage and runStage\nMatch the owning Build and candidate\nVerify a settled no-start and no prior continuation", "subject")
    proof = step("3. stages.mjs: checkAdmissionRecovery\nRecheck the live prerequisite: loaded extensions,\noriginal report identity, or backup storage", "proof")
    held = step("Hold this stage; no new dispatch\nRead the linked attempt if already used\nReconcile conflicting or uncertain evidence\nRoute missing proof to its owner", "held")
    successor = step("4. stages.mjs: runStage\nReserve one fixed successor and copy the assignment\nKeep the role, candidate and repair accounting", "successor")
    dispatch = step("5. Normal SDK dispatch and binding (indirect)\nSuccessor receipt links the original refusal and proof", "dispatch")
    refused = step("6. Stop this continuation\nReconcile the new hold with its owner\nNo second automatic attempt", "refused")

    entry >> flow("read saved refusal") >> subject
    subject >> flow("verified original subject") >> proof
    subject >> flow("duplicate, changed, active or uncertain") >> held
    proof >> flow("missing or unchanged") >> held
    proof >> flow("verified correction and subject recheck") >> successor
    successor >> flow("reservation acquired") >> dispatch
    successor >> flow("conflicting reservation") >> held
    dispatch >> flow("successor refused") >> refused
